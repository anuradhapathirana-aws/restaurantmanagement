<?php

namespace App\Core\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\SettingScope;
use Illuminate\Database\Eloquent\Casts\Attribute;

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
            'origin' => ChangeOrigin::class,
        ];
    }

    /**
     * Always stored as JSON text, null included: a nullable setting cleared at this
     * level (no logo) is stored as JSON null and overrides the inherited value. The
     * built-in json cast would write SQL NULL, which the NOT NULL column refuses.
     *
     * @return Attribute<mixed, mixed>
     */
    protected function value(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): mixed => $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR),
            set: fn (mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR),
        );
    }
}
