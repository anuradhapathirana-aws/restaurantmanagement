<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a setting value is stored. The lowest level that has a value wins: terminal, then outlet, then global, then the default in code. */
enum SettingScope: string implements HasLabel
{
    case Global = 'global';
    case Outlet = 'outlet';
    case Terminal = 'terminal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Global => 'Installation',
            self::Outlet => 'Outlet',
            self::Terminal => 'Terminal',
        };
    }
}
