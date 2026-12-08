<?php

namespace App\Modules\Orders\Totals;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The bill maths (spec §2.7, configuration-plan.md §5). Pure: no database, no settings lookup.
 * With the default rules and every line at 18% it gives exactly the prototype's totals():
 *   subtotal → − line discounts (rounded once on the sum) → − order discount (capped at what
 *   is left) → + service on the net → tax per rate on net + service → total.
 * The POS (pos-app cartRules.ts) follows the same steps for instant feedback; this is the
 * official result.
 */
final class OrderTotals
{
    private const WORK_SCALE = 10;

    /**
     * @param  list<TotalsLine>  $lines
     * @param  'percent'|'amount'|null  $discountType
     */
    public function calculate(array $lines, ?string $discountType, ?string $discountValue, string $serviceRate, TotalsRules $rules): Totals
    {
        $r = fn (BigDecimal $x): BigDecimal => $x->toScale($rules->decimals, $rules->roundingMode);
        $zero = BigDecimal::zero();

        // 1–2. Subtotal; line discounts rounded once on the sum.
        $gross = [];
        $rawDiscounts = [];
        foreach ($lines as $i => $line) {
            $gross[$i] = BigDecimal::of($line->unitPrice)->multipliedBy($line->quantity);
            $rawDiscounts[$i] = $gross[$i]->multipliedBy($line->discountPercent)->dividedBy(100, self::WORK_SCALE, RoundingMode::HalfUp);
        }
        $subtotal = array_reduce($gross, fn (BigDecimal $a, BigDecimal $b): BigDecimal => $a->plus($b), $zero);
        $lineDiscount = $r(array_reduce($rawDiscounts, fn (BigDecimal $a, BigDecimal $b): BigDecimal => $a->plus($b), $zero));

        // 3. Order discount on what is left, never more than that.
        $left = $subtotal->minus($lineDiscount);
        $orderDiscount = match ($discountType) {
            'percent' => BigDecimal::min($r($left->multipliedBy($discountValue ?? '0')->dividedBy(100, self::WORK_SCALE, RoundingMode::HalfUp)), $left),
            'amount' => BigDecimal::min(BigDecimal::of($discountValue ?? '0'), $left),
            default => $zero,
        };
        $orderDiscount = BigDecimal::max($orderDiscount, $zero);

        // 4–5. Net and service.
        $net = $subtotal->minus($r($lineDiscount->plus($orderDiscount)));
        $service = $r($net->multipliedBy($serviceRate)->dividedBy(100, self::WORK_SCALE, RoundingMode::HalfUp));

        // 6. Tax: each line's share of the net (after its own discount and its part of the
        // order discount) plus its share of the service charge. The last line takes what is
        // left, so the shares add up to net and service exactly (one rate = the prototype).
        $weights = [];
        foreach ($lines as $i => $line) {
            $weights[$i] = $gross[$i]->minus($rawDiscounts[$i]);
        }
        $netShares = $this->shares($net, $weights);
        $serviceShares = $rules->serviceTaxable ? $this->shares($service, $netShares) : array_map(fn (): BigDecimal => $zero, $netShares);

        $groups = [];
        foreach ($lines as $i => $line) {
            $taxable = $netShares[$i]->plus($serviceShares[$i]);
            $groups[$line->taxRateId] ??= ['rate' => BigDecimal::of($line->taxRate), 'taxable' => $zero, 'tax' => $zero];
            $groups[$line->taxRateId]['taxable'] = $groups[$line->taxRateId]['taxable']->plus($taxable);
            if ($rules->taxPerLine) {
                $groups[$line->taxRateId]['tax'] = $groups[$line->taxRateId]['tax']->plus($r($this->taxOn($taxable, $line->taxRate, $rules)));
            }
        }

        $taxLines = [];
        $tax = $zero;
        foreach ($groups as $rateId => $group) {
            $groupTax = $rules->taxPerLine ? $group['tax'] : $r($this->taxOn($group['taxable'], (string) $group['rate'], $rules));
            $tax = $tax->plus($groupTax);
            $taxLines[$rateId] = ['rate' => (string) $group['rate']->toScale(2), 'taxable' => (string) $r($group['taxable']), 'tax' => (string) $groupTax];
        }

        // 7. Total (tax already inside the prices when they include it).
        $total = $r($net->plus($service)->plus($rules->pricesIncludeTax ? $zero : $tax));

        // 8. Cash rounding of the bill itself, only for applies_to = all.
        $rounding = $zero;
        if ($rules->cashRoundAll) {
            $step = BigDecimal::of($rules->cashStep);
            $steps = $total->dividedBy($step, 0, $rules->cashRoundDown ? RoundingMode::Down : RoundingMode::HalfUp);
            $rounding = $steps->multipliedBy($step)->minus($total);
        }

        return new Totals(
            subtotal: (string) $r($subtotal),
            lineDiscountTotal: (string) $lineDiscount,
            lineDiscounts: array_map(fn (BigDecimal $d): string => (string) $r($d), array_values($rawDiscounts)),
            orderDiscount: (string) $r($orderDiscount),
            net: (string) $r($net),
            service: (string) $service,
            taxLines: $taxLines,
            tax: (string) $r($tax),
            total: (string) $total,
            rounding: (string) $r($rounding),
        );
    }

    /**
     * Splits an amount in proportion to the weights; the last share takes the remainder.
     *
     * @param  array<int, BigDecimal>  $weights
     * @return array<int, BigDecimal>
     */
    private function shares(BigDecimal $amount, array $weights): array
    {
        $sum = array_reduce($weights, fn (BigDecimal $a, BigDecimal $b): BigDecimal => $a->plus($b), BigDecimal::zero());
        $shares = [];
        $given = BigDecimal::zero();
        $last = array_key_last($weights);
        foreach ($weights as $i => $weight) {
            $share = $i === $last ? $amount->minus($given)
                : ($sum->isZero() ? BigDecimal::zero() : $amount->multipliedBy($weight)->dividedBy($sum, self::WORK_SCALE, RoundingMode::HalfUp));
            $shares[$i] = $share;
            $given = $given->plus($share);
        }

        return $shares;
    }

    /** Tax on an amount: added on top, or the part already inside a tax-inclusive price. */
    private function taxOn(BigDecimal $amount, string $rate, TotalsRules $rules): BigDecimal
    {
        return $rules->pricesIncludeTax
            ? $amount->multipliedBy($rate)->dividedBy(BigDecimal::of(100)->plus($rate), self::WORK_SCALE, RoundingMode::HalfUp)
            : $amount->multipliedBy($rate)->dividedBy(100, self::WORK_SCALE, RoundingMode::HalfUp);
    }
}
