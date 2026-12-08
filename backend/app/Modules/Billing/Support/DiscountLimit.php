<?php

namespace App\Modules\Billing\Support;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use Brick\Math\BigDecimal;

/**
 * The cashier discount limit (spec §9, prototype discOver): above discounts.cashier_limit_percent
 * (10), or an amount above that share of what is left after line discounts, a manager approves.
 */
final class DiscountLimit
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function percentFor(Terminal $terminal): string
    {
        return (string) BigDecimal::of($this->settings->for($terminal)->string('discounts.cashier_limit_percent'))->toScale(2);
    }

    /**
     * @param  'percent'|'amount'  $type
     * @param  string  $base  what is left after line discounts (only an amount needs it)
     */
    public static function isOver(string $type, string $value, string $base, string $limitPercent): bool
    {
        $value = BigDecimal::of($value);

        return $type === 'percent'
            ? $value->isGreaterThan($limitPercent)
            : $value->isGreaterThan(BigDecimal::of($base)->multipliedBy($limitPercent)->dividedBy(100, 4));
    }
}
