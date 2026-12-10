<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a stock item is for (inventory-plan §3). Retail items are sold as they are, one for one. */
enum StockItemKind: string implements HasLabel
{
    case Ingredient = 'ingredient';
    case Retail = 'retail';
    case Prep = 'prep';
    case Consumable = 'consumable';
    case Packaging = 'packaging';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ingredient => 'Ingredient',
            self::Retail => 'Retail (sold as is)',
            self::Prep => 'Prepared in house',
            self::Consumable => 'Consumable',
            self::Packaging => 'Packaging',
        };
    }
}
