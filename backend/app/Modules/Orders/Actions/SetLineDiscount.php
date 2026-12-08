<?php

namespace App\Modules\Orders\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Support\OpenOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/orders/{order}/lines/{line}/discount: Discount % on a line already on the server (a sent
 * line, spec §9: its quantity and note are locked, its discount is not), saved at once (F9 D2).
 */
final class SetLineDiscount
{
    public function __construct(
        private readonly ApplyLineDiscount $apply,
        private readonly RecalculateOrder $recalculate,
    ) {}

    /** @throws ValidationException */
    public function handle(Order $order, string $lineId, string $percent, ?string $approvalId, Terminal $terminal, User $by): Order
    {
        return DB::transaction(function () use ($order, $lineId, $percent, $approvalId, $terminal, $by): Order {
            $locked = OpenOrders::lock($order, $terminal);
            $line = OrderLine::query()->where('order_id', $locked->getKey())->whereKey($lineId)->lockForUpdate()->first();
            if ($line === null || $line->status === LineStatus::Voided) {
                throw ValidationException::withMessages(['line' => 'This item is no longer on the order. Refresh and try again.']);
            }

            if ($this->apply->handle($line, $percent, $approvalId, $terminal, $by)) {
                $this->recalculate->handle($locked);
                OrderChanged::dispatch($locked->outlet_id, $locked->getKey());
            }

            return $locked;
        });
    }
}
