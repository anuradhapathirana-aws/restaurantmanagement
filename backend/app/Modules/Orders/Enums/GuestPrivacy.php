<?php

namespace App\Modules\Orders\Enums;

use Filament\Support\Contracts\HasLabel;

/** How much of a guest's details a record keeps (database-plan §4). */
enum GuestPrivacy: string implements HasLabel
{
    /** The guest agreed: a customers row is found by phone or added. */
    case Saved = 'saved';

    /** Kept on this record only, blanked after privacy.unsaved_details_days. */
    case NotSaved = 'not_saved';

    /** No name, phone or address. */
    case Anonymous = 'anonymous';

    public function getLabel(): string
    {
        return match ($this) {
            self::Saved => 'Saved to guest list',
            self::NotSaved => 'This order only',
            self::Anonymous => 'No details',
        };
    }
}
