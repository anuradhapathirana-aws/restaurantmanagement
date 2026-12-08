<?php

namespace App\Modules\Orders\Totals;

use App\Core\Settings\ResolvedSettings;
use Brick\Math\RoundingMode;

/** The settings the totals follow (configuration-plan.md §5), read once per calculation. */
final readonly class TotalsRules
{
    public function __construct(
        public int $decimals = 2,
        public RoundingMode $roundingMode = RoundingMode::HalfUp,
        public bool $taxPerLine = false,
        public bool $pricesIncludeTax = false,
        public bool $serviceTaxable = true,
        public bool $cashRoundAll = false,
        public int $cashStep = 1,
        public bool $cashRoundDown = false,
    ) {}

    public static function from(ResolvedSettings $settings): self
    {
        return new self(
            decimals: $settings->int('money.decimals'),
            roundingMode: match ($settings->string('money.rounding_mode')) {
                'half_even' => RoundingMode::HalfEven,
                'up' => RoundingMode::Up,
                'down' => RoundingMode::Down,
                default => RoundingMode::HalfUp,
            },
            taxPerLine: $settings->string('tax.rounding_level') === 'per_line',
            pricesIncludeTax: $settings->bool('tax.prices_include_tax'),
            serviceTaxable: $settings->bool('tax.service_charge_taxable'),
            cashRoundAll: $settings->bool('money.cash_rounding.enabled') && $settings->string('money.cash_rounding.applies_to') === 'all',
            cashStep: max(1, $settings->int('money.cash_rounding.step')),
            cashRoundDown: $settings->string('money.cash_rounding.method') === 'down',
        );
    }
}
