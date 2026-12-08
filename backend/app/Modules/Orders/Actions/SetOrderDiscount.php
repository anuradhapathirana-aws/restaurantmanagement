<?php

namespace App\Modules\Orders\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OpenOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/orders/{order}/discount: the order discount of an order already on the server, saved
 * at once (F9 D2), so every terminal sees it. An order not saved yet carries it on its first Send.
 */
final class SetOrderDiscount
{
    public function __construct(
        private readonly ApplyOrderDiscount $apply,
        private readonly RecalculateOrder $recalculate,
    ) {}

    /**
     * @param  array{type: string, value: string|int|float, reason_id?: string|null}|null  $discount
     *
     * @throws ValidationException
     */
    public function handle(Order $order, ?array $discount, ?string $approvalId, Terminal $terminal, User $by): Order
    {
        return DB::transaction(function () use ($order, $discount, $approvalId, $terminal, $by): Order {
            $locked = OpenOrders::lock($order, $terminal);
            $this->recalculate->handle($locked);

            if ($this->apply->handle($locked, $discount, $approvalId, $terminal, $by)) {
                $this->recalculate->handle($locked);
                OrderChanged::dispatch($locked->outlet_id, $locked->getKey());
            }

            return $locked;
        });
    }
}
