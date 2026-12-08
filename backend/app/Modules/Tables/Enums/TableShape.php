<?php

namespace App\Modules\Tables\Enums;

use Filament\Support\Contracts\HasLabel;

/** A table's style, set by the admin so the cashier knows what the guests sit at (spec §6). */
enum TableShape: string implements HasLabel
{
    case Rect = 'rect';
    case Round = 'round';
    case UShape = 'u_shape';
    case TShape = 't_shape';
    case Long = 'long';

    /** "U-shape (curved)": the tile tooltip, the context bar, the toasts. */
    public function getLabel(): string
    {
        return match ($this) {
            self::Rect => 'Rectangle',
            self::Round => 'Round',
            self::UShape => 'U-shape (curved)',
            self::TShape => 'T-shape',
            self::Long => 'Long (I-shape)',
        };
    }
}
