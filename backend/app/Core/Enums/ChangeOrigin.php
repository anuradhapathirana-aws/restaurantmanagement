<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a menu or settings change was made: the hotel server (edge) or the client's cloud node. */
enum ChangeOrigin: string implements HasLabel
{
    case Edge = 'edge';
    case Cloud = 'cloud';

    public function getLabel(): string
    {
        return match ($this) {
            self::Edge => 'Hotel server',
            self::Cloud => 'Cloud',
        };
    }
}
