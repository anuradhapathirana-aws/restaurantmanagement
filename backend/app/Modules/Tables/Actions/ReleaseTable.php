<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clear on a dine-in order with nothing sent (prototype clear, releaseIfEmpty): the order is
 * closed and its tables are free again. "Table T4 released." Lines saved but not sent (no
 * station) are voided; an order with sent items is refused (voids come with F9). A seated
 * reservation's order puts the booking back to Reserved with its advance (F8).
 */
final class ReleaseTable
{
    public const HAS_SENT = 'Items on this order were sent to the kitchen or bar. Void them before releasing the table.';

    public function __construct(private readonly ReopenReservation $reopen) {}

    /** @return array{order: Order, tables: string, reservation: string|null} the booking that is Reserved again (F8), for the toast */
    public function handle(Order $order, Terminal $terminal, User $by): array
    {
        return DB::transaction(function () use ($order, $terminal, $by): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->sole();
            Seating::assertOpen($locked);
            if ($locked->lines()->where('status', LineStatus::Sent)->exists()) {
                throw ValidationException::withMessages(['order' => self::HAS_SENT]);
            }

            $tables = Seating::lock($terminal->outlet_id, Seating::tablesOf($locked)->modelKeys());
            $codes = Seating::codes(Seating::tablesOf($locked));
            $locked->lines()->where('status', LineStatus::Pending)->update(['status' => LineStatus::Voided, 'voided_at' => now()]);
            Seating::release($locked, $tables);
            $locked->forceFill(['status' => OrderStatus::Closed])->save();
            $reservation = $this->reopen->handle($locked);

            activity('tables')->performedOn($locked)->causedBy($by)->event('table_released')
                ->withProperties(['tables' => $tables->pluck('code')->all(), 'terminal' => $terminal->code])
                ->log("Table {$codes} released, order {$locked->number} closed");
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['order' => $locked, 'tables' => $codes, 'reservation' => $reservation];
        });
    }
}
