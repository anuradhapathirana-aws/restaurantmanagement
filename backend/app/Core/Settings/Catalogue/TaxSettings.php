<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/**
 * Tax pricing and rounding. The service charge rate is per outlet and order type
 * (outlet_order_types). The default tax rate is tax_rates.is_default (Menu module, F2), not a setting.
 */
final class TaxSettings extends SettingGroup
{
    public function name(): string
    {
        return 'tax';
    }

    public function label(): string
    {
        return 'Tax';
    }

    protected function settings(): array
    {
        return [
            $this->define('prices_include_tax', T::Bool, false, self::g(), 'Prices include tax', help: 'Off: VAT is added on top, as in the prototype.'),
            $this->define('rounding_level', T::Enum, 'per_bill_rate', self::g(), 'Round tax', options: ['per_bill_rate', 'per_line'], optionLabels: ['per_bill_rate' => 'Once per bill, for each tax rate', 'per_line' => 'On each line']),
            $this->define('service_charge_taxable', T::Bool, true, self::g(), 'VAT on the service charge'),
        ];
    }
}
