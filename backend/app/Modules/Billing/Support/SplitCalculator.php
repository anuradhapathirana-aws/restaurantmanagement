<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\BillSplitMode;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Each guest's share of a split bill (spec §10, prototype splitParts). Pure maths, the same as
 * the POS (pos-app features/billing/split.ts):
 *
 * - Equal shares: the amount due ÷ guests, cut down to the cent; the last guest takes the rest.
 * - By item: each guest's items (after their line discounts) × amount due ÷ all items, to the
 *   cent; the last guest takes the rest. So service charge and VAT are shared in proportion to
 *   each guest's items.
 *
 * Each part also gets its share of the subtotal, discounts, service and tax, in proportion to its
 * total, the last part taking the rest, so the parts add up to the bill exactly.
 */
final class SplitCalculator
{
    public const MIN_GUESTS = 2;

    public const MAX_GUESTS = 8;

    public const EMPTY_GUEST = 'Every guest needs at least one item, or lower the number of guests.';

    private const SCALE = 10;

    /**
     * @param  array{subtotal: string, discount: string, service: string, tax: string, due: string}  $bill  the order's totals and what is left to pay
     * @param  list<array{id: string, amount: string}>  $lines  each line's amount after its own discount (unrounded is fine)
     * @param  array<string, int>  $assign  line id → guest (0-based), by item only
     * @return list<array{part_no: int, subtotal: string, discount_amount: string, service_amount: string, tax_amount: string, total: string, line_ids: list<string>}>
     *
     * @throws ValidationException
     */
    public function parts(BillSplitMode $mode, int $guests, array $bill, array $lines, array $assign = []): array
    {
        if ($guests < self::MIN_GUESTS || $guests > self::MAX_GUESTS) {
            throw ValidationException::withMessages(['split.guests' => 'Split the bill between 2 and 8 guests.']);
        }

        $due = BigDecimal::of($bill['due']);
        $totals = [];
        $lineIds = array_fill(0, $guests, []);

        if ($mode === BillSplitMode::Equal) {
            $base = $due->multipliedBy(100)->dividedBy($guests, 0, RoundingMode::Down)->dividedBy(100, 2);
            for ($g = 0; $g < $guests; $g++) {
                $totals[$g] = $g < $guests - 1 ? $base : $due->minus($base->multipliedBy($guests - 1));
            }
        } else {
            $unassigned = count(array_filter($lines, fn (array $l): bool => ! isset($assign[$l['id']])));
            if ($unassigned > 0) {
                throw ValidationException::withMessages(['split.assign' => $unassigned === 1 ? '1 item not given to a guest yet.' : "{$unassigned} items not given to a guest yet."]);
            }

            $byGuest = array_fill(0, $guests, BigDecimal::zero());
            $all = BigDecimal::zero();
            foreach ($lines as $line) {
                $g = $assign[$line['id']];
                if ($g < 0 || $g >= $guests) {
                    throw ValidationException::withMessages(['split.assign' => self::EMPTY_GUEST]);
                }
                $byGuest[$g] = $byGuest[$g]->plus($line['amount']);
                $all = $all->plus($line['amount']);
                $lineIds[$g][] = $line['id'];
            }
            if (in_array([], $lineIds, true)) {
                throw ValidationException::withMessages(['split.assign' => self::EMPTY_GUEST]);
            }

            $given = BigDecimal::zero();
            for ($g = 0; $g < $guests; $g++) {
                $totals[$g] = $g < $guests - 1
                    ? ($all->isZero() ? BigDecimal::zero() : $byGuest[$g]->multipliedBy($due)->dividedBy($all, 2, RoundingMode::HalfUp))
                    : $due->minus($given);
                $given = $given->plus($totals[$g]);
            }
        }

        $shares = [];
        foreach (['subtotal', 'discount', 'service', 'tax'] as $key) {
            $shares[$key] = $this->shareOut(BigDecimal::of($bill[$key]), $totals, $due);
        }

        $parts = [];
        foreach ($totals as $g => $total) {
            $parts[] = [
                'part_no' => $g + 1,
                'subtotal' => (string) $shares['subtotal'][$g],
                'discount_amount' => (string) $shares['discount'][$g],
                'service_amount' => (string) $shares['service'][$g],
                'tax_amount' => (string) $shares['tax'][$g],
                'total' => (string) $total->toScale(2),
                'line_ids' => $lineIds[$g],
            ];
        }

        return $parts;
    }

    /**
     * An amount shared in proportion to the part totals, the last part taking the rest.
     *
     * @param  array<int, BigDecimal>  $totals
     * @return array<int, BigDecimal>
     */
    private function shareOut(BigDecimal $amount, array $totals, BigDecimal $due): array
    {
        $out = [];
        $given = BigDecimal::zero();
        $last = array_key_last($totals);
        foreach ($totals as $g => $total) {
            $out[$g] = $g === $last ? $amount->minus($given)
                : ($due->isZero() ? BigDecimal::zero() : $amount->multipliedBy($total)->dividedBy($due, self::SCALE, RoundingMode::HalfUp)->toScale(2, RoundingMode::HalfUp));
            $given = $given->plus($out[$g]);
        }

        return $out;
    }
}
