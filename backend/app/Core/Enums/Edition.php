<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** Installer presets (installation-profile §2). Only a label: the module flags are what the code checks. */
enum Edition: string implements HasLabel
{
    case Hotel = 'hotel';
    case Restaurant = 'restaurant';
    case Lite = 'lite';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hotel => 'Hotel',
            self::Restaurant => 'Restaurant',
            self::Lite => 'POS Lite',
        };
    }
}
