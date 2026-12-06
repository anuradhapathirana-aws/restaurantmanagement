<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** Currency and date display. The timezone stays in APP_TIMEZONE. */
final class LocaleSettings extends SettingGroup
{
    public function name(): string
    {
        return 'locale';
    }

    public function label(): string
    {
        return 'Language and currency';
    }

    protected function settings(): array
    {
        return [
            $this->define('currency_code', T::String, 'LKR', self::g(), 'Currency code'),
            $this->define('currency_symbol', T::String, 'LKR', self::g(), 'Currency symbol'),
            $this->define('symbol_position', T::Enum, 'before', self::g(), 'Symbol position', options: ['before', 'after'], optionLabels: ['before' => 'Before the amount (LKR 1,650)', 'after' => 'After the amount (1,650 LKR)']),
            $this->define('thousand_separator', T::String, ',', self::g(), 'Thousand separator'),
            $this->define('decimal_separator', T::String, '.', self::g(), 'Decimal separator'),
            $this->define('date_format', T::String, 'ddd D MMM', self::g(), 'Date format', help: '"Mon 30 Nov".'),
            $this->define('time_format', T::Enum, '24h', self::g(), 'Time format', options: ['24h', '12h'], optionLabels: ['24h' => '24-hour (20:15)', '12h' => '12-hour (8:15 PM)']),
            $this->define('language', T::String, 'en', self::gt(), 'Language'),
        ];
    }
}
