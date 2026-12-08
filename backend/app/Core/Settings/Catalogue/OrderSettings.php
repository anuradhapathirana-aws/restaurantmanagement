<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** What the cart does after Send, Print bill and payment (spec §2.8). */
final class OrderSettings extends SettingGroup
{
    public function name(): string
    {
        return 'orders';
    }

    public function label(): string
    {
        return 'Orders';
    }

    public function managerEditable(): bool
    {
        return true;
    }

    protected function settings(): array
    {
        $after = ['stay', 'clear', 'tables'];
        $labels = ['stay' => 'Stay on the order', 'clear' => 'Start a new order', 'tables' => 'Go to Tables'];

        return [
            $this->define('default_guests', T::Int, 2, self::go(), 'Guests on a new table', min: 1, max: 30, help: 'Capped at the table\'s seats.'),
            $this->define('undo_seconds', T::Int, 6, self::go(), 'Undo time (seconds)', min: 0, max: 30),
            $this->define('buffet_grace_minutes', T::Int, 90, self::go(), 'Buffet session stays the default for (minutes after it ends)', min: 0, max: 240, help: 'A new buffet order starts with the session running now. After a session ends it stays the default this long, for late guests; then the next session takes over.'),
            $this->define('after_send', T::Enum, 'stay', self::got(), 'After Send', options: $after, optionLabels: $labels),
            $this->define('after_bill', T::Enum, 'stay', self::got(), 'After Print bill', options: $after, optionLabels: $labels),
            $this->define('after_payment', T::Enum, 'clear', self::got(), 'After payment', options: ['clear', 'tables'], optionLabels: $labels),
        ];
    }
}
