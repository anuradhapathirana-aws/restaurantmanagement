<?php

namespace App\Modules\Kitchen\Actions;

use App\Models\User;
use App\Modules\Kitchen\Events\TicketsReprinted;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Orders\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reprint (spec §5): every ticket of the order again, marked COPY, and logged
 * ("Reprints are marked COPY and logged."). Printed after the commit (TicketsReprinted).
 */
final class ReprintOrderTickets
{
    /**
     * @return Collection<int, KitchenTicket>
     *
     * @throws ValidationException
     */
    public function handle(Order $order, User $by): Collection
    {
        return DB::transaction(function () use ($order, $by): Collection {
            $tickets = KitchenTicket::query()->where('order_id', $order->getKey())->inSendOrder()->lockForUpdate()->get();
            if ($tickets->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Nothing has been sent for this order yet.']);
            }

            foreach ($tickets as $ticket) {
                $ticket->increment('reprint_count');
            }

            activity('kitchen')->performedOn($order)->causedBy($by)->event('tickets_reprinted')
                ->withProperties(['tickets' => $tickets->pluck('number')->all()])
                ->log("Tickets reprinted for {$order->number}");

            TicketsReprinted::dispatch($tickets->modelKeys(), $by->getKey());

            return $tickets;
        });
    }
}
