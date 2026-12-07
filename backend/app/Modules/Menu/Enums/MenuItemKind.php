<?php

namespace App\Modules\Menu\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a menu item is. Retail = bought in and sold as it is (bottled water, a milk packet). */
enum MenuItemKind: string implements HasLabel
{
    case Dish = 'dish';
    case Drink = 'drink';
    case Retail = 'retail';
    case BuffetCover = 'buffet_cover';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dish => 'Dish',
            self::Drink => 'Drink',
            self::Retail => 'Bought-in item',
            self::BuffetCover => 'Buffet cover',
            self::Other => 'Other',
        };
    }
}
