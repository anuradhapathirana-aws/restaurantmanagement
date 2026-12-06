<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

final class CashupSettings extends SettingGroup
{
    public function name(): string
    {
        return 'cashup';
    }

    public function label(): string
    {
        return 'Cash-up';
    }

    protected function settings(): array
    {
        return [
            $this->define('opening_float_default', T::Money, '10000.00', self::go(), 'Opening float', min: 0),
            $this->define('float_quick_amounts', T::List, ['5000.00', '10000.00', '15000.00', '20000.00'], self::go(), 'Opening float quick amounts', itemType: T::Money),
            $this->define('denominations', T::List, ['5000.00', '2000.00', '1000.00', '500.00', '100.00', '50.00', '20.00', '10.00', '5.00', '2.00', '1.00'], self::g(), 'Notes and coins', itemType: T::Money),
            $this->define('blind_count', T::Bool, false, self::go(), 'Hide the expected cash while counting'),
        ];
    }
}
