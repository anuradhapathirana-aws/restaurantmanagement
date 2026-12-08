<?php

namespace App\Modules\Kitchen\Support;

use App\Core\Settings\SettingsRepository;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Models\KitchenTicketLine;
use App\Modules\Orders\Support\OrderLabel;

/**
 * What a KOT/BOT slip says (spec §5, prototype paperTicket), in one place for the POS (View
 * tickets, Reprint) and the printer (KitchenTicketRenderer):
 *
 *   KITCHEN ORDER TICKET / KOT-0038 / *** VOID *** / label (+ section) / type, guests: n /
 *   Order A-0119, POS-01, Nimali / date time / 2 x Name, - option, * note / NOTE: … / n item(s)
 *
 * Load the ticket with TicketPaper::RELATIONS first.
 */
final class TicketPaper
{
    public const RELATIONS = ['station.printer', 'order', 'terminal', 'sentBy', 'lines'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @return array{id: string, number: string, station: string, title: string, is_void: bool, is_copy: bool, label: string, section: string|null,
     *               type_label: string, guests: int, order_number: string, terminal: string, staff: string, date: string, time: string,
     *               lines: list<array{quantity: int, name: string, options: list<string>, note: string|null}>, order_note: string|null, item_count: int,
     *               printer: array{name: string, address: string}|null}
     */
    public function for(KitchenTicket $ticket, bool $copy = false): array
    {
        $order = $ticket->order;
        $printer = $ticket->station->printer;
        $at = $ticket->sent_at->timezone((string) config('app.timezone'));
        $twelveHour = $this->settings->for($ticket->terminal)->string('locale.time_format') === '12h';

        return [
            'id' => $ticket->getKey(),
            'number' => $ticket->number,
            'station' => $ticket->station->name,
            'title' => $ticket->station->ticket_title,
            'is_void' => $ticket->kind === TicketKind::Void,
            'is_copy' => $copy,
            'label' => OrderLabel::for($order),
            'section' => null, // the table's section, with tables (F6)
            'type_label' => $order->order_type->getLabel(),
            'guests' => $order->guests,
            'order_number' => $order->number,
            'terminal' => $ticket->terminal->code,
            'staff' => $ticket->sentBy->shortName(),
            'date' => $at->format('d/m/Y'),
            'time' => $at->format($twelveHour ? 'g:i A' : 'H:i'),
            'lines' => $ticket->lines->map(fn (KitchenTicketLine $l): array => [
                'quantity' => $l->quantity,
                'name' => $l->item_name,
                'options' => $l->options(),
                'note' => $l->note,
            ])->values()->all(),
            'order_note' => $order->note,
            'item_count' => (int) $ticket->lines->sum('quantity'),
            'printer' => $printer === null ? null : ['name' => $printer->name, 'address' => $printer->address()],
        ];
    }
}
