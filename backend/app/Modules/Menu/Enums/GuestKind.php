<?php

namespace App\Modules\Menu\Enums;

use Filament\Support\Contracts\HasLabel;

/** A buffet guest: each kind has its own cover dish and price (spec §4). */
enum GuestKind: string implements HasLabel
{
    case Adult = 'adult';
    case Child = 'child';

    public function getLabel(): string
    {
        return match ($this) {
            self::Adult => 'Adult',
            self::Child => 'Child',
        };
    }
}
