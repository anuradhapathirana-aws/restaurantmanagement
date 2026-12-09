<?php

namespace App\Modules\Printing\Jobs;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Billing\Support\AdvancePaper;
use App\Modules\Billing\Support\BillPaper;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Events\PrintFailed;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Renderers\BillRenderer;
use App\Modules\Printing\Renderers\KitchenTicketRenderer;
use App\Modules\Printing\Renderers\ShiftReportRenderer;
use App\Modules\Printing\Transport\PrinterTransport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Prints one print job (architecture-plan §3.6: printing is always queued): a kitchen ticket (F5),
 * a bill, a receipt or the cash drawer's pulse (F10), an advance receipt (F8), an X or Z report (F11). Tries 3 times with a growing wait; after the
 * last failure the job is marked failed, the printer remembers when it last failed, and the
 * outlet's screens show the alert (F5 D6).
 */
final class PrintDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds before the 2nd and 3rd tries */
    public array $backoff = [5, 15];

    public function __construct(public readonly string $printJobId) {}

    public function handle(PrinterTransport $transport, TicketPaper $paper, KitchenTicketRenderer $renderer, BillPaper $billPaper, BillRenderer $billRenderer, AdvancePaper $advancePaper, ShiftReportRenderer $reportRenderer): void
    {
        $job = PrintJob::query()->with('printer')->find($this->printJobId);
        if ($job === null || $job->status === PrintJobStatus::Done) {
            return;
        }

        $job->forceFill(['status' => PrintJobStatus::Printing, 'attempts' => $job->attempts + 1])->save();

        $printable = $job->printable;
        $bytes = match (true) {
            $printable instanceof KitchenTicket => $renderer->render($paper->for($printable->loadMissing(TicketPaper::RELATIONS), $job->is_copy), $job->printer->paper_mm, $job->copies),
            $job->document === PrintDocument::Drawer => $billRenderer->drawer(),
            $printable instanceof ShiftReport => $reportRenderer->render($printable->data, $job->printer->paper_mm),
            $printable instanceof Advance => $billRenderer->advance($advancePaper->for($printable), $job->printer->paper_mm, $job->copies),
            $printable instanceof Receipt => $billRenderer->render(
                $billPaper->for($printable->order()->firstOrFail(), $printable->terminal()->firstOrFail(), $printable->issuedBy()->firstOrFail(), $printable),
                $job->printer->paper_mm,
                $job->copies,
            ),
            $printable instanceof Order && $job->document === PrintDocument::Bill => $billRenderer->render(
                $billPaper->for(
                    $printable,
                    Terminal::query()->findOrFail($job->terminal_id ?? $printable->terminal_id),
                    User::query()->findOrFail($job->requested_by ?? $printable->opened_by),
                ),
                $job->printer->paper_mm,
                $job->copies,
            ),
            default => throw new LogicException("Print job {$job->getKey()}: nothing to print for {$job->printable_type}."),
        };

        $transport->send($job->printer, $bytes);

        $job->forceFill(['status' => PrintJobStatus::Done, 'printed_at' => now(), 'last_error' => null])->save();
    }

    public function failed(?Throwable $e): void
    {
        $job = PrintJob::query()->with('printer', 'printable')->find($this->printJobId);
        if ($job === null) {
            return;
        }

        $job->forceFill(['status' => PrintJobStatus::Failed, 'last_error' => Str::limit((string) $e?->getMessage(), 1000)])->save();
        $job->printer->forceFill(['last_error_at' => now()])->save();

        $what = match (true) {
            $job->document === PrintDocument::Drawer => 'The cash drawer',
            $job->printable instanceof KitchenTicket, $job->printable instanceof Receipt, $job->printable instanceof Advance => $job->printable->number,
            $job->printable instanceof ShiftReport => $job->printable->number ?? 'The X report',
            $job->printable instanceof Order => "The bill of order {$job->printable->number}",
            default => $job->document->getLabel(),
        };
        PrintFailed::dispatch(
            $job->printer->outlet_id,
            $job->getKey(),
            'The '.Str::lcfirst($job->printer->name)." ({$job->printer->address()}) is not answering. {$what} did not ".($job->document === PrintDocument::Drawer ? 'open.' : 'print.'),
        );
    }
}
