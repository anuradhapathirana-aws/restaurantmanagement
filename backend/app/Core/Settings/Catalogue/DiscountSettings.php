<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

final class DiscountSettings extends SettingGroup
{
    public function name(): string
    {
        return 'discounts';
    }

    public function label(): string
    {
        return 'Discounts';
    }

    protected function settings(): array
    {
        return [
            $this->define('cashier_limit_percent', T::Decimal, '10.00', self::go(), 'Cashier discount limit (%)', min: 0, max: 100, help: 'A bigger discount needs a manager.'),
            $this->define('require_reason', T::Bool, true, self::go(), 'Discounts need a reason'),
            $this->define('allow_line_discount', T::Bool, true, self::go(), 'Allow discounts on single items'),
        ];
    }
}
