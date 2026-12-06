<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** Per-terminal behaviour (configuration-plan §4, device). */
final class DeviceSettings extends SettingGroup
{
    public function name(): string
    {
        return 'device';
    }

    public function label(): string
    {
        return 'Terminals';
    }

    public function managerEditable(): bool
    {
        return true;
    }

    protected function settings(): array
    {
        return [
            // 'keyboard' is reserved for the compact non-touch screen, added when it is designed.
            $this->define('input_mode', T::Enum, 'touch', self::t(), 'Screen', options: ['touch']),
            $this->define('onscreen_keyboard', T::Bool, true, self::t(), 'On-screen keyboard starts on'),
            $this->define('theme', T::Enum, 'system', self::t(), 'Theme', options: ['system', 'light', 'dark'], optionLabels: ['system' => 'Follow the device']),
            $this->define('sounds', T::Bool, true, self::t(), 'Sounds'),
            $this->define('offline_direct_print', T::Bool, true, self::gt(), 'Print straight to the printers when the server is unreachable'),
            $this->define('offline_resume', T::Bool, true, self::g(), 'The last person signed in can carry on when the server is unreachable'),
            $this->define('version_check_minutes', T::Int, 5, self::gt(), 'Check for menu and settings changes every (minutes)', min: 1, max: 60),
        ];
    }
}
