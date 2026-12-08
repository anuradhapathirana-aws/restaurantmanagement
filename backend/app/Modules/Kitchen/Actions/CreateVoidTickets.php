<?php

namespace App\Modules\Kitchen\Actions;

use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Kitchen\Events\TicketsSent;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\OrderLineModifier;
use Illuminate\Database\Eloquent\Collection;

/**
 * A void of sent items (spec §9, prototype lineVoid / void-do): one "*** VOID ***" ticket per
 * station, numbered in the station's own sequence (KOT-0040), each item with the void reason as
 * its note. Lines with no station had no ticket, so they get none. Runs inside the void's
 * transaction; printing (when kitchen.print_void_ticket is on) and the displays hear of it after
 * the commit (TicketsSent).
 */
final class CreateVoidTickets
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /**
     * @param  Collection<int, OrderLine>  $lines  the sent lines being voided
     * @return Collection<int, KitchenTicket>
     */
    public function handle(Order $order, Collection $lines, Terminal $terminal, User $by, ?string $reason): Collection
    {
        $lines = $lines->filter(fn (OrderLine $l): bool => $l->station_id !== null)->sortBy('position')->values();
        if ($lines->isEmpty()) {
            return new Collection;
        }
        $lines->load('modifiers');

        $ticketNames = MenuItem::withTrashed()->whereKey($lines->pluck('menu_item_id')->unique()->all())->pluck('ticket_name', 'id');
        $stations = Station::withTrashed()->whereKey($lines->pluck('station_id')->unique()->all())->orderBy('sort')->orderBy('name')->get();
        $now = now();
        $tickets = new Collection;

        foreach ($stations as $station) {
            $ticket = KitchenTicket::query()->create([
                'outlet_id' => $order->outlet_id,
                'station_id' => $station->getKey(),
                'order_id' => $order->getKey(),
                'number' => $this->numbers->handle(DocumentType::KitchenTicket, $station, "{$station->ticket_prefix}-"),
                'kind' => TicketKind::Void,
                'status' => TicketStatus::New,
                'sent_by' => $by->getKey(),
                'terminal_id' => $terminal->getKey(),
                'sent_at' => $now,
            ]);

            foreach ($lines->where('station_id', $station->getKey())->values() as $position => $line) {
                /** @var OrderLine $line */
                $ticket->lines()->create([
                    'order_line_id' => $line->getKey(),
                    'quantity' => $line->quantity,
                    'item_name' => $ticketNames->get($line->menu_item_id) ?: $line->item_name,
                    'modifiers_text' => $line->modifiers->sortBy('position')->map(fn (OrderLineModifier $m): string => $m->name)->implode(', ') ?: null,
                    'note' => $reason,
                    'position' => $position,
                ]);
            }

            $tickets->push($ticket);
        }

        TicketsSent::dispatch($order->outlet_id, $tickets->modelKeys(), $by->getKey());

        return $tickets;
    }
}
