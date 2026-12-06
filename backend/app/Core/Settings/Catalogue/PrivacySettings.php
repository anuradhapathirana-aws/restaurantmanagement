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
        ];
    }
}
