<?php

namespace App\Modules\Printing\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum PrintJobStatus: string implements HasColor, HasIcon, HasLabel
{
    case Queued = 'queued';
    case Printing = 'printing';
    case Done = 'done';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => 'Waiting',
            self::Printing => 'Printing',
            self::Done => 'Printed',
            self::Failed => 'Failed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Queued, self::Printing => 'info',
            self::Done => 'success',
            self::Failed => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Queued => Heroicon::OutlinedClock,
            self::Printing => Heroicon::OutlinedPrinter,
            self::Done => Heroicon::OutlinedCheckCircle,
            self::Failed => Heroicon::OutlinedExclamationTriangle,
        };
    }
}
