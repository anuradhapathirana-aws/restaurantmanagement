<?php

namespace App\Modules\Orders\Actions;

use App\Core\Settings\SettingsRepository;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Totals\OrderTotals;
use App\Modules\Orders\Totals\TotalsLine;
use App\Modules\Orders\Totals\TotalsRules;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Sets an order's official totals from its lines (configuration-plan.md §5). Voided lines
 * don't count. Writes each line's discount and total, the order's totals and its tax lines.
 * Paid and voided orders keep their stored totals, so a setting change never alters a past bill.
 * Used from F5 on (Send, Hold, Print bill, discounts…), inside the caller's transaction.
 */
final class RecalculateOrder
{
    public function __construct(
        private readonly OrderTotals $totals,
        private readonly SettingsRepository $settings,
    ) {}

    public function handle(Order $order): Order
    {
        if (in_array($order->status, [OrderStatus::Paid, OrderStatus::Voided], true)) {
            return $order;
        }

        $lines = $order->lines()->where('status', '!=', LineStatus::Voided)->get()->values();
        $rules = TotalsRules::from($this->settings->for($order->terminal ?? $order->outlet));

        $result = $this->totals->calculate(
            $lines->map(fn (OrderLine $l): TotalsLine => new TotalsLine(
                (string) BigDecimal::of($l->unit_price)->plus($l->modifiers_total),
                $l->quantity,
                $l->discount_percent,
                $l->tax_rate_id,
                $l->tax_rate,
            ))->all(),
            $order->discount_type?->value,
            $order->discount_value,
            $order->service_rate,
            $rules,
        );

        return DB::transaction(function () use ($order, $lines, $result): Order {
            foreach ($lines as $i => $line) {
                $gross = BigDecimal::of($line->unit_price)->plus($line->modifiers_total)->multipliedBy($line->quantity);
                $line->forceFill([
                    'discount_amount' => $result->lineDiscounts[$i],
                    'line_total' => (string) $gross->minus($result->lineDiscounts[$i]),
                ])->save();
            }

            $total = BigDecimal::of($result->total)->plus($result->rounding);
            $order->forceFill([
                'subtotal' => $result->subtotal,
                'line_discount_total' => $result->lineDiscountTotal,
                'discount_amount' => $result->orderDiscount,
                'service_amount' => $result->service,
                'tax_amount' => $result->tax,
                'total' => $result->total,
                'rounding_amount' => $result->rounding,
                'balance_due' => (string) BigDecimal::max($total->minus($order->advance_applied ?? '0'), BigDecimal::zero()),
            ])->save();

            $order->taxLines()->delete();
            foreach ($result->taxLines as $rateId => $tax) {
                $order->taxLines()->create(['tax_rate_id' => $rateId, 'rate' => $tax['rate'], 'taxable_amount' => $tax['taxable'], 'tax_amount' => $tax['tax']]);
            }

            return $order;
        });
    }
}
