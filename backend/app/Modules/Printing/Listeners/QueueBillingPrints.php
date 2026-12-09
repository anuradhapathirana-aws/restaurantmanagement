<?php

namespace App\Modules\Printing\Listeners;

use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Modules\Billing\Enums\ShiftReportKind;
use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Billing\Events\CashDrawerOpened;
use App\Modules\Billing\Events\ReceiptIssued;
use App\Modules\Billing\Events\ShiftReportPrinted;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\CashDrawerEvent;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use Illuminate\Database\Eloquent\Model;

/**
 * Bills and receipts go to the terminal's receipt printer after the commit (spec §10; CLAUDE.md:
 * never print inside a transaction):
 *
 * - Print bill: one bill.
 * - A payment: the receipt, when receipts.auto_print is on, receipts.copies slips (0 prints none);
 *   and the cash drawer opens when a tender asks for it (cash) and the terminal has a drawer.
 *
 * - An X or Z report (F11): one slip. The Drawer key's no-sale (F11): the drawer pulse.
 *
 * A terminal with no receipt printer, or a switched-off one, prints nothing: the POS still shows
 * the paper on screen.
 */
final class QueueBillingPrints
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function bill(BillPrinted $event): void
    {
        $terminal = Terminal::query()->with('receiptPrinter')->find($event->terminalId);
        $order = Order::query()->find($event->orderId);
        if ($terminal === null || $order === null) {
            return;
        }

        $this->queue($terminal, $order, PrintDocument::Bill, 1, $event->userId);
    }

    public function receipt(ReceiptIssued $event): void
    {
        $receipt = Receipt::query()->with('terminal.receiptPrinter')->find($event->receiptId);
        if ($receipt === null) {
            return;
        }
        $terminal = $receipt->terminal;

        if ($event->opensDrawer && $terminal->has_cash_drawer) {
            $this->queue($terminal, $receipt, PrintDocument::Drawer, 1, $event->userId);
        }

        $settings = $this->settings->for($terminal);
        $copies = $settings->int('receipts.copies');
        if ($settings->bool('receipts.auto_print') && $copies > 0) {
            $this->queue($terminal, $receipt, PrintDocument::Receipt, $copies, $event->userId);
        }
    }

    /**
     * An advance taken or refunded (spec §8): its receipt (one slip; a reprint is the same slip),
     * and the drawer when cash goes in or out.
     */
    public function advance(AdvancePrintRequested $event): void
    {
        $terminal = Terminal::query()->with('receiptPrinter')->find($event->terminalId);
        $advance = Advance::query()->find($event->advanceId);
        if ($terminal === null || $advance === null) {
            return;
        }

        if ($event->opensDrawer && $terminal->has_cash_drawer) {
            $this->queue($terminal, $advance, PrintDocument::Drawer, 1, $event->userId);
        }
        if ($event->receipt) {
            $this->queue($terminal, $advance, PrintDocument::AdvanceReceipt, 1, $event->userId);
        }
    }

    /** An X or Z report (spec §11): one slip on the terminal's receipt printer. */
    public function shiftReport(ShiftReportPrinted $event): void
    {
        $terminal = Terminal::query()->with('receiptPrinter')->find($event->terminalId);
        $report = ShiftReport::query()->find($event->reportId);
        if ($terminal === null || $report === null) {
            return;
        }

        $this->queue($terminal, $report, $report->kind === ShiftReportKind::Z ? PrintDocument::ZReport : PrintDocument::XReport, 1, $event->userId);
    }

    /** The Drawer key (spec §11): the drawer pulse, when the terminal has a drawer. */
    public function drawer(CashDrawerOpened $event): void
    {
        $terminal = Terminal::query()->with('receiptPrinter')->find($event->terminalId);
        $drawerEvent = CashDrawerEvent::query()->find($event->eventId);
        if ($terminal === null || $drawerEvent === null || ! $terminal->has_cash_drawer) {
            return;
        }

        $this->queue($terminal, $drawerEvent, PrintDocument::Drawer, 1, $event->userId);
    }

    private function queue(Terminal $terminal, Model $printable, PrintDocument $document, int $copies, ?string $userId): void
    {
        $printer = $terminal->receiptPrinter;
        if (! $printer instanceof Printer || ! $printer->is_active) {
            return;
        }

        $job = PrintJob::query()->create([
            'printer_id' => $printer->getKey(),
            'terminal_id' => $terminal->getKey(),
            'printable_type' => $printable->getMorphClass(),
            'printable_id' => $printable->getKey(),
            'document' => $document,
            'is_copy' => false,
            'copies' => $copies,
            'status' => PrintJobStatus::Queued,
            'requested_by' => $userId,
        ]);

        PrintDocumentJob::dispatch($job->getKey());
    }
}
