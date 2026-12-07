<?php

namespace App\Modules\Orders\Totals;

/**
 * The result, as decimal strings at money.decimals.
 * `total` is what the bill shows before cash rounding; `rounding` is added only with
 * cash rounding for every payment (applies_to = all).
 */
final readonly class Totals
{
    /**
     * @param  list<string>  $lineDiscounts  each line's discount, rounded, for display
     * @param  array<string, array{rate: string, taxable: string, tax: string}>  $taxLines  by tax rate id
     */
    public function __construct(
        public string $subtotal,
        public string $lineDiscountTotal,
        public array $lineDiscounts,
        public string $orderDiscount,
        public string $net,
        public string $service,
        public array $taxLines,
        public string $tax,
        public string $total,
        public string $rounding,
    ) {}
}
