<?php

namespace App\Modules\Inventory\Settings;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;
use App\Core\Settings\SettingVisibility;

/**
 * Settings → Inventory (configuration-plan §4 `inventory`), registered only while the module is on.
 * None reach the terminals. `auto_sold_out` waits for F20 (how a sold-out dish shows on the POS).
 */
final class InventorySettings extends SettingGroup
{
    public function name(): string
    {
        return 'inventory';
    }

    public function label(): string
    {
        return 'Inventory';
    }

    protected function settings(): array
    {
        $admin = SettingVisibility::Admin;

        return [
            $this->define('allow_negative_stock', T::Bool, true, self::g(), 'Allow stock to go below zero', visibility: $admin, help: 'A sale is never blocked by stock. Switched off, a document that would take an item below zero can\'t be posted.'),
            $this->define('costing_method', T::Enum, 'wac', self::g(), 'Costing method', visibility: $admin, options: ['wac'], optionLabels: ['wac' => 'Weighted average cost']),
            $this->define('purchase_tax_in_cost', T::Bool, false, self::g(), 'Purchase tax is part of stock cost', visibility: $admin, help: 'Off when the hotel claims back the VAT it pays on purchases.'),
            $this->define('adjustment_approval_threshold', T::Money, '10000.00', self::g(), 'Adjustments above this need a manager PIN', visibility: $admin, min: 0),
            $this->define('target_food_cost_percent', T::Decimal, '35.00', self::go(), 'Target food cost (%)', visibility: $admin, min: 0, max: 100, help: 'Recipes whose ingredients cost more than this share of the price show in red.'),
            $this->define('count_approval_threshold', T::Money, '10000.00', self::g(), 'Stock counts with a difference above this need a manager PIN', visibility: $admin, min: 0),
        ];
    }
}
