<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;
use App\Core\Settings\SettingVisibility;

final class SecuritySettings extends SettingGroup
{
    public function name(): string
    {
        return 'security';
    }

    public function label(): string
    {
        return 'Security';
    }

    protected function settings(): array
    {
        return [
            $this->define('pin_length', T::Int, 4, self::g(), 'PIN length', min: 4, max: 6),
            $this->define('pin_max_attempts', T::Int, 5, self::g(), 'Wrong PINs before a lockout', min: 3, max: 20, visibility: SettingVisibility::Admin),
            $this->define('pin_lockout_minutes', T::Int, 5, self::g(), 'Lockout (minutes)', min: 1, max: 60, visibility: SettingVisibility::Admin),
            $this->define('auto_lock_idle_minutes', T::Int, 0, self::gt(), 'Lock after idle minutes (0 = off)', min: 0, max: 240),
        ];
    }
}
