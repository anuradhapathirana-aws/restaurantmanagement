<?php

namespace App\Modules\Printing\Jobs;

use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Events\PrintFailed;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Renderers\KitchenTicketRenderer;
use App\Modules\Printing\Transport\PrinterTransport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Prints one print job (architecture-plan §3.6: printing is always queued). Tries 3 times with
 * a growing wait; after the last failure the job is marked failed, the printer remembers when it
 * last failed, and the outlet's screens show the alert (F5 D6).
 */
final class PrintDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds before the 2nd and 3rd tries */
    public array $backoff = [5, 15];

    public function __construct(public readonly string $printJobId) {}

    public function handle(PrinterTransport $transport, TicketPaper $paper, KitchenTicketRenderer $renderer): void
    {
        $job = PrintJob::query()->with('printer')->find($this->printJobId);
        if ($job === null || $job->status === PrintJobStatus::Done) {
            return;
        }

        $job->forceFill(['status' => PrintJobStatus::Printing, 'attempts' => $job->attempts + 1])->save();

        $ticket = $job->printable;
        if (! $ticket instanceof KitchenTicket) {
            throw new LogicException("Print job {$job->getKey()}: nothing to print for {$job->printable_type}.");
        }
        $ticket->loadMissing(TicketPaper::RELATIONS);

        $transport->send($job->printer, $renderer->render($paper->for($ticket, $job->is_copy), $job->printer->paper_mm, $job->copies));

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

        $what = $job->printable instanceof KitchenTicket ? $job->printable->number : $job->document->getLabel();
        PrintFailed::dispatch(
            $job->printer->outlet_id,
            $job->getKey(),
            'The '.Str::lcfirst($job->printer->name)." ({$job->printer->address()}) is not answering. {$what} did not print.",
        );
    }
}
