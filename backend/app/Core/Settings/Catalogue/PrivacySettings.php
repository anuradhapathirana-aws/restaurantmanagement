<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;
use App\Core\Settings\SettingVisibility;

/** Guests who don't want to share details (database-plan §4). */
final class PrivacySettings extends SettingGroup
{
    public function name(): string
    {
        return 'privacy';
    }

    public function label(): string
    {
        return 'Guest privacy';
    }

    protected function settings(): array
    {
        return [
            $this->define('unsaved_details_days', T::Int, 30, self::g(), 'Blank "this order only" details after (days)', min: 1, max: 3650, visibility: SettingVisibility::Admin),
            $this->define('allow_anonymous_reservations', T::Bool, true, self::g(), 'Allow reservations with no guest details'),
            $this->define('phone_country_code', T::Int, 94, self::g(), 'Country code for phone numbers', min: 1, max: 999, help: 'A local number such as 077 123 4567 is saved as +94 77 123 4567, so a guest is found whichever way the number is typed.'),
        ];
    }
}
