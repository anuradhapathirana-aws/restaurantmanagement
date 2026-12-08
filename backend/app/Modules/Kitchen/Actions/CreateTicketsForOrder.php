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
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\OrderLineModifier;
use Illuminate\Database\Eloquent\Collection;

/**
 * Send's ticket step (spec §5, prototype sendOrder): the order's unsent lines that go to a
 * station, grouped by station, one ticket per station, each numbered in the station's own
 * sequence (KOT-0038, BOT-0015). The lines become sent. Lines with no station (buffet covers,
 * counter items) get no ticket and stay pending. Runs inside Send's transaction; printing and
 * the displays hear of the tickets after it commits (TicketsSent).
 */
final class CreateTicketsForOrder
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /** @return Collection<int, KitchenTicket> */
    public function handle(Order $order, Terminal $terminal, User $by): Collection
    {
        $lines = $order->lines()
            ->where('status', LineStatus::Pending)
            ->whereNotNull('station_id')
            ->with('modifiers')
            ->orderBy('position')
            ->lockForUpdate()
            ->get();

        if ($lines->isEmpty()) {
            return new Collection;
        }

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
                'kind' => TicketKind::Order,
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
                    'note' => $line->note,
                    'position' => $position,
                ]);
                $line->forceFill(['status' => LineStatus::Sent, 'sent_at' => $now, 'ticket_number' => $ticket->number])->save();
            }

            $tickets->push($ticket);
        }

        TicketsSent::dispatch($order->outlet_id, $tickets->modelKeys(), $by->getKey());

        return $tickets;
    }
}
