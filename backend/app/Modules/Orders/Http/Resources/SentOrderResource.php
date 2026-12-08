<?php

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Send's answer: the order's number and totals as the server worked them out, each line's
 * status and ticket number ("KOT-0038" chips in the cart), and the new tickets as paper for
 * View tickets.
 *
 * @property array{order: Order, tickets: Collection<int, KitchenTicket>} $resource
 */
final class SentOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        ['order' => $order, 'tickets' => $tickets] = $this->resource;
        $order->load(['lines' => fn ($q) => $q->orderBy('position')]);
        $ticketOf = KitchenTicket::query()
            ->join('kitchen_ticket_lines', 'kitchen_ticket_lines.kitchen_ticket_id', '=', 'kitchen_tickets.id')
            ->where('kitchen_tickets.order_id', $order->getKey())
            ->where('kitchen_tickets.kind', TicketKind::Order)
            ->pluck('kitchen_tickets.number', 'kitchen_ticket_lines.order_line_id');
        $tickets->load(TicketPaper::RELATIONS);
        $paper = app(TicketPaper::class);

        return [
            'order' => OrderResource::make($order)->toArray($request),
            'lines' => $order->lines->map(fn (OrderLine $l): array => [
                'id' => $l->getKey(),
                'kind' => $l->kind->value,
                'status' => $l->status->value,
                'ticket' => $ticketOf->get($l->getKey()),
                'unit_price' => $l->unit_price,
                'modifiers_total' => $l->modifiers_total,
                'line_total' => $l->line_total,
            ])->values()->all(),
            'tickets' => $tickets->map(fn (KitchenTicket $t): array => $paper->for($t))->values()->all(),
        ];
    }
}
