<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OpenOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/orders/{order}/bill (spec §10, prototype bill): the order shows "Bill printed"
 * (purple on the floor plan) and its bill prints on the terminal's receipt printer. The POS sends
 * any unsent items first, as the prototype; an order with items still unsent is refused. The time is
 * the latest print ("Bill printed at 20:14").
 */
final class PrintBill
{
    public const UNSENT = 'Send the new items before printing the bill.';

    public function __construct(private readonly RecalculateOrder $recalculate) {}

    /** @throws ValidationException */
    public function handle(Order $order, Terminal $terminal, User $by): Order
    {
        return DB::transaction(function () use ($order, $terminal, $by): Order {
            $locked = OpenOrders::lock($order, $terminal);
            if ($locked->lines()->where('status', LineStatus::Pending)->exists()) {
                throw ValidationException::withMessages(['order' => self::UNSENT]);
            }
            if (! $locked->lines()->where('status', '!=', LineStatus::Voided)->exists()) {
                throw ValidationException::withMessages(['order' => 'Add a dish to send it to the kitchen or bar.']);
            }

            $this->recalculate->handle($locked);
            $locked->forceFill([
                'status' => OrderStatus::BillPrinted,
                'bill_printed_at' => now(),
            ])->save();

            activity('billing')->performedOn($locked)->causedBy($by)->event('bill_printed')
                ->withProperties(['order' => $locked->number, 'total' => $locked->total, 'terminal' => $terminal->code])
                ->log("Bill printed for order {$locked->number}");

            BillPrinted::dispatch($locked->getKey(), $terminal->getKey(), $by->getKey());
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return $locked;
        });
    }
}
