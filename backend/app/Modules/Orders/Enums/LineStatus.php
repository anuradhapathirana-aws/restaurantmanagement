<?php

namespace App\Modules\Orders\Enums;

use Filament\Support\Contracts\HasLabel;

/** A line is pending until Send; a sent line never changes, it can only be voided (spec §2.4, §9). */
enum LineStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Voided = 'voided';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Not sent',
            self::Sent => 'Sent',
            self::Voided => 'Voided',
        };
    }
}
