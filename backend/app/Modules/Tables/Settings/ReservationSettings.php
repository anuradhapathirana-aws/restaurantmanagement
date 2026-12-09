<?php

namespace App\Modules\Tables\Settings;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/**
 * Table reservations (spec §8, configuration-plan "reservations"): the prototype's hold, slots,
 * party size and advance. Registered by the Tables module, so with Tables off there is no tab.
 */
final class ReservationSettings extends SettingGroup
{
    public function name(): string
    {
        return 'reservations';
    }

    public function label(): string
    {
        return 'Reservations';
    }

    public function managerEditable(): bool
    {
        return true;
    }

    protected function settings(): array
    {
        return [
            $this->define('hold_hours', T::Decimal, '2.00', self::go(), 'Hold a table before and after the booking (hours)', min: 0.5, max: 12, help: 'Another booking can\'t take the table within this time either side. The floor plan marks today\'s booked tables Reserved.'),
            $this->define('slot_minutes', T::Int, 30, self::go(), 'Booking times every (minutes)', min: 5, max: 120),
            $this->define('first_slot', T::Time, '11:00', self::go(), 'First booking time'),
            $this->define('last_slot', T::Time, '22:30', self::go(), 'Last booking time'),
            $this->define('default_time', T::Time, '20:00', self::go(), 'Booking time shown first'),
            $this->define('max_guests', T::Int, 30, self::go(), 'Most guests on one booking', min: 1, max: 255),
            $this->define('advance_per_guest', T::Money, '1000.00', self::go(), 'Advance per guest', min: 0, help: 'The advance first shown is this amount times the guests.'),
            $this->define('advance_quick_amounts', T::List, ['5000.00', '10000.00'], self::go(), 'Advance quick amounts', itemType: T::Money, help: 'Shown after the per-guest amount.'),
            $this->define('refund_cutoff_hours', T::Int, 24, self::go(), 'Full refund if cancelled at least (hours before)', min: 0, max: 720, help: 'Printed on the advance receipt.'),
        ];
    }
}
