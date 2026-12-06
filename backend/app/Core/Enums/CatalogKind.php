<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a catalog version counts. */
enum CatalogKind: string implements HasLabel
{
    case Menu = 'menu';
    case Settings = 'settings';
    case Tables = 'tables';

    public function getLabel(): string
    {
        return match ($this) {
            self::Menu => 'Menu',
            self::Settings => 'Settings',
            self::Tables => 'Tables',
        };
    }
}
