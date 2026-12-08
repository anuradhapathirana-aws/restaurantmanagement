<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** Kitchen and bar tickets: how many print, and when a card on the display turns amber or red (spec §5). */
final class KitchenSettings extends SettingGroup
{
    public function name(): string
    {
        return 'kitchen';
    }

    public function label(): string
    {
        return 'Kitchen';
    }

    public function managerEditable(): bool
    {
        return true;
    }

    protected function settings(): array
    {
        return [
            $this->define('ticket_warn_minutes', T::Int, 10, self::go(), 'Ticket turns amber after (minutes)', min: 1, max: 120),
            $this->define('ticket_late_minutes', T::Int, 15, self::go(), 'Ticket turns red after (minutes)', min: 1, max: 180),
            $this->define('kot_copies', T::Int, 1, self::go(), 'Copies of each kitchen and bar ticket', min: 1, max: 3),
            $this->define('print_void_ticket', T::Bool, true, self::go(), 'Print a void ticket when a sent item is voided'),
        ];
    }
}
