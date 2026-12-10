<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a stock count covers at its location (inventory-plan §5). */
enum CountScope: string implements HasLabel
{
    /** Every item stocked at the location, or with stock there. */
    case Full = 'full';
    /** Those items in one category (and its sub-categories). */
    case Category = 'category';
    /** Items picked one by one. */
    case Selected = 'selected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Full => 'Whole location',
            self::Category => 'One category',
            self::Selected => 'Chosen items',
        };
    }
}
