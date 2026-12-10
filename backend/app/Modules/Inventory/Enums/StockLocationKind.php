<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where stock physically sits (inventory-plan §3): the main store, a kitchen, a bar, an outlet store, the minibar. */
enum StockLocationKind: string implements HasLabel
{
    case Store = 'store';
    case Kitchen = 'kitchen';
    case Bar = 'bar';
    case Outlet = 'outlet';
    case Minibar = 'minibar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Store => 'Store',
            self::Kitchen => 'Kitchen',
            self::Bar => 'Bar',
            self::Outlet => 'Outlet store',
            self::Minibar => 'Minibar',
        };
    }
}
