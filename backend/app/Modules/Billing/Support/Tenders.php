<?php

namespace App\Modules\Billing\Support;

use App\Core\Settings\ResolvedSettings;
use App\Modules\Billing\Models\PaymentMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The payment dialog's rules on the server (spec §10, prototype tender-add / pay-done):
 *
 * - Only cash (a method that allows change) can be more than what is left; it gives change.
 * - Every other method is capped at what is left.
 * - Together the tenders must cover the amount due.
 * - Cash rounding for cash payments only (configuration-plan §5, money.cash_rounding with
 *   applies_to = cash_only): what cash has to cover is rounded to the step; the difference is the
 *   payment's rounding. (applies_to = all is already inside the order's total.)
 *
 * Change comes out of the cash tenders in order, so each row keeps what it applied to the bill.
 */
final class Tenders
{
    public const ONLY_CASH_OVER = 'Only cash can be more than what is left to pay.';

    public const NOT_COVERED = 'The payments don\'t cover the amount due.';

    /**
     * @param  list<array{method: PaymentMethod, amount: string, reference: string|null}>  $tenders
     * @return array{rows: list<array{method: PaymentMethod, amount: string, tendered: string|null, change: string, rounding: string, reference: string|null}>, change: string, rounding: string, settled: string}
     *
     * @throws ValidationException
     */
    public function settle(string $due, array $tenders, ResolvedSettings $settings): array
    {
        $dueAmount = BigDecimal::of($due);
        $zero = BigDecimal::zero();
        $cash = $zero;
        $other = $zero;
        foreach ($tenders as $t) {
            $t['method']->allows_change ? $cash = $cash->plus($t['amount']) : $other = $other->plus($t['amount']);
        }

        if ($other->isGreaterThan($dueAmount)) {
            throw ValidationException::withMessages(['tenders' => self::ONLY_CASH_OVER]);
        }

        $cashDue = $dueAmount->minus($other);
        $rounding = $zero;
        if ($cash->isPositive() && $cashDue->isPositive() && $this->roundsCash($settings)) {
            $step = BigDecimal::of(max(1, $settings->int('money.cash_rounding.step')));
            $mode = $settings->string('money.cash_rounding.method') === 'down' ? RoundingMode::Down : RoundingMode::HalfUp;
            $rounding = $cashDue->dividedBy($step, 0, $mode)->multipliedBy($step)->minus($cashDue);
            $cashDue = $cashDue->plus($rounding);
        }

        if ($cash->isLessThan($cashDue) || ($cash->isPositive() && ! $cashDue->isPositive())) {
            throw ValidationException::withMessages(['tenders' => $cash->isLessThan($cashDue) ? self::NOT_COVERED : self::ONLY_CASH_OVER]);
        }

        $change = $cash->minus($cashDue);
        $left = $change;
        $roundingLeft = $rounding;
        $rows = [];
        foreach ($tenders as $t) {
            $amount = BigDecimal::of($t['amount']);
            $row = ['method' => $t['method'], 'amount' => (string) $amount->toScale(2), 'tendered' => null, 'change' => '0.00', 'rounding' => '0.00', 'reference' => $t['reference']];
            if ($t['method']->allows_change) {
                $take = BigDecimal::min($left, $amount);
                $left = $left->minus($take);
                $row['amount'] = (string) $amount->minus($take)->toScale(2);
                $row['tendered'] = (string) $amount->toScale(2);
                $row['change'] = (string) $take->toScale(2);
                $row['rounding'] = (string) $roundingLeft->toScale(2);
                $roundingLeft = $zero;
            }
            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'change' => (string) $change->toScale(2),
            'rounding' => (string) $rounding->toScale(2),
            'settled' => (string) $dueAmount->plus($rounding)->toScale(2),
        ];
    }

    private function roundsCash(ResolvedSettings $settings): bool
    {
        return $settings->bool('money.cash_rounding.enabled') && $settings->string('money.cash_rounding.applies_to') === 'cash_only';
    }
}
