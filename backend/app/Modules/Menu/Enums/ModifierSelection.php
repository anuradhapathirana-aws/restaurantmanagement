<?php

namespace App\Modules\Menu\Enums;

use Filament\Support\Contracts\HasLabel;

/** Options dialog (spec §2.5): single groups default to their first option; multi = "(choose any)". */
enum ModifierSelection: string implements HasLabel
{
    case Single = 'single';
    case Multi = 'multi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Single => 'Choose one',
            self::Multi => 'Choose any',
        };
    }
}
