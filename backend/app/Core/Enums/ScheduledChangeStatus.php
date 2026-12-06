<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** "Apply from" changes. */
enum ScheduledChangeStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Applied => 'Applied',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Failed',
        };
    }
}
