<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** Rounding of every money step (configuration-plan §5). */
final class MoneySettings extends SettingGroup
{
    public function name(): string
    {
        return 'money';
    }

    public function label(): string
    {
        return 'Money and rounding';
    }

    protected function settings(): array
    {
        return [
            $this->define('decimals', T::Int, 2, self::g(), 'Decimal places', min: 0, max: 2),
            $this->define('rounding_mode', T::Enum, 'half_up', self::g(), 'Rounding mode', options: ['half_up', 'half_even', 'up', 'down'], optionLabels: ['half_up' => 'Half up (0.5 goes up)', 'half_even' => 'Half to even', 'up' => 'Always up', 'down' => 'Always down']),
            $this->define('cash_rounding.enabled', T::Bool, false, self::go(), 'Cash rounding'),
            $this->define('cash_rounding.step', T::Int, 1, self::go(), 'Round cash to the nearest', options: [1, 5, 10]),
            $this->define('cash_rounding.applies_to', T::Enum, 'cash_only', self::go(), 'Cash rounding applies to', options: ['cash_only', 'all'], optionLabels: ['cash_only' => 'Cash payments only', 'all' => 'Every payment']),
            $this->define('cash_rounding.method', T::Enum, 'nearest', self::go(), 'Cash rounding method', options: ['nearest', 'down'], optionLabels: ['nearest' => 'To the nearest step', 'down' => 'Always down']),
        ];
    }
}
