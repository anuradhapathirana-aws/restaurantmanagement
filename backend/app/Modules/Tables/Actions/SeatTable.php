<?php

namespace App\Modules\Tables\Actions;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Actions\StartOrder;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;

/**
 * Tap a free table (spec §6, prototype seat): a new dine-in order sits there at once, numbered,
 * with orders.default_guests capped at the table's seats. Two terminals tapping the same table:
 * the second is refused ("Table T4 is no longer free.").
 */
final class SeatTable
{
    public function __construct(
        private readonly StartOrder $start,
        private readonly RecalculateOrder $recalculate,
        private readonly SettingsRepository $settings,
    ) {}

    public function handle(DiningTable $table, Terminal $terminal, User $by): Order
    {
        $guests = $this->settings->for($terminal)->int('orders.default_guests');

        return DB::transaction(function () use ($table, $terminal, $by, $guests): Order {
            $locked = Seating::lock($terminal->outlet_id, [$table->getKey()])->sole();
            Seating::assertFree($locked);
            Reservations::assertNotReservedToday($locked, Seating::NOT_FREE);

            $order = $this->start->handle($terminal, $by, OrderType::DineIn);
            $order->guests = max(1, min($guests, $locked->seats));
            $order->save();
            Seating::seat($order, $locked, primary: true);
            $this->recalculate->handle($order);

            activity('tables')->performedOn($order)->causedBy($by)->event('table_seated')
                ->withProperties(['tables' => [$locked->code], 'terminal' => $terminal->code])
                ->log("Table {$locked->code} opened, order {$order->number}");
            OrderChanged::dispatch($order->outlet_id, $order->getKey());

            return $order;
        });
    }
}
