<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** single_pc = server and POS on one Windows PC with USB printers and no other devices. */
enum InstallType: string implements HasLabel
{
    case Lan = 'lan';
    case SinglePc = 'single_pc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Lan => 'Hotel network',
            self::SinglePc => 'Single PC',
        };
    }
}
