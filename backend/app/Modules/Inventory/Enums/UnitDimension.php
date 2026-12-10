<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a unit measures (schema.dbml `units.dimension`). Each stock item keeps one base unit: g, ml or pcs. */
enum UnitDimension: string implements HasLabel
{
    case Mass = 'mass';
    case Volume = 'volume';
    case Count = 'count';

    public function getLabel(): string
    {
        return match ($this) {
            self::Mass => 'Weight',
            self::Volume => 'Volume',
            self::Count => 'Count',
        };
    }
}
