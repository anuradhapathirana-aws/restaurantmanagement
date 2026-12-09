<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\SettleAdvance;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Orders\Events\OrderPaid;
use Brick\Math\BigDecimal;

/**
 * The bill an advance was on is paid (architecture-plan §3.2): the advance is used, by the shift
 * that issued the last receipt, inside the payment's transaction.
 *
 * An advance bigger than the bill (spec §8, F8 D5): the bill closes at LKR 0.00 with no tenders
 * and the rest is returned to the guest by the advance's method. In cash it leaves this till's
 * drawer, so the drawer opens; cash-up counts it as an advance refund. No manager PIN: the guest
 * is owed it.
 */
final class UseAdvanceOnPaidOrder
{
    public function __construct(private readonly SettleAdvance $settle) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $advances = Advance::query()->with('method')->where('used_on_order_id', $order->getKey())
            ->where('status', AdvanceStatus::Held)->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
        if ($advances->isEmpty()) {
            return;
        }

        $last = Receipt::query()->with('issuedBy')->where('order_id', $order->getKey())->latest('issued_at')->latest('id')->first();
        $left = BigDecimal::of($order->total);
        foreach ($advances as $advance) {
            $covers = BigDecimal::min($left, BigDecimal::of($advance->amount));
            $left = $left->minus($covers);
            $returned = BigDecimal::of($advance->amount)->minus($covers)->toScale(2);

            $this->settle->handle($advance, AdvanceStatus::Used, $last->shift_id ?? $order->shift_id, $last?->issuedBy, returned: (string) $returned);

            if ($returned->isPositive() && $last !== null && $advance->method->opens_drawer) {
                AdvancePrintRequested::dispatch($advance->getKey(), $last->terminal_id, $last->issued_by, false, true);
            }
        }
    }
}
