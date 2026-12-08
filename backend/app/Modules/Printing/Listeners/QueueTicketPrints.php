<?php

namespace App\Modules\Printing\Listeners;

use App\Core\Settings\SettingsRepository;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Events\TicketsReprinted;
use App\Modules\Kitchen\Events\TicketsSent;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;

/**
 * Tickets go to their station's printer after Send commits (CLAUDE.md: never print inside a
 * transaction). One print job per ticket, printing kitchen.kot_copies slips; a reprint prints
 * one slip marked COPY. A station with no printer, or a switched-off one, prints nothing: its
 * tickets show only on the display. A ticket the Tauri POS already printed offline (F21) is
 * never printed again. A VOID ticket prints only while kitchen.print_void_ticket is on; the
 * displays show it either way (F9 D5).
 */
final class QueueTicketPrints
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function sent(TicketsSent $event): void
    {
        $this->queue($event->ticketIds, $event->userId, copy: false);
    }

    public function reprinted(TicketsReprinted $event): void
    {
        $this->queue($event->ticketIds, $event->userId, copy: true);
    }

    /** @param list<string> $ticketIds */
    private function queue(array $ticketIds, ?string $userId, bool $copy): void
    {
        $tickets = KitchenTicket::query()->whereKey($ticketIds)->with('station.printer', 'terminal')->inSendOrder()->get();

        foreach ($tickets as $ticket) {
            $printer = $ticket->station->printer;
            if ($printer === null || ! $printer->is_active || ($ticket->printed_offline_at !== null && ! $copy)) {
                continue;
            }
            if ($ticket->kind === TicketKind::Void && ! $this->settings->for($ticket->terminal)->bool('kitchen.print_void_ticket')) {
                continue;
            }

            $job = PrintJob::query()->create([
                'printer_id' => $printer->getKey(),
                'printable_type' => $ticket->getMorphClass(),
                'printable_id' => $ticket->getKey(),
                'document' => $ticket->kind === TicketKind::Void ? PrintDocument::Void : PrintDocument::Kot,
                'is_copy' => $copy,
                'copies' => $copy ? 1 : max(1, $this->settings->for($ticket->terminal)->int('kitchen.kot_copies')),
                'status' => PrintJobStatus::Queued,
                'requested_by' => $userId,
            ]);

            PrintDocumentJob::dispatch($job->getKey());
        }
    }
}
