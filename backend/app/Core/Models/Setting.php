<?php

namespace App\Core\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\SettingScope;

/**
 * One stored setting value. Only values that differ from the code default are stored.
 * Read settings through App\Core\Settings\SettingsRepository, never from this model.
 */
class Setting extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => SettingScope::class,
            'value' => 'json',
            'origin' => ChangeOrigin::class,
        ];
    }
}
