<?php

namespace App\Core\Settings;

use InvalidArgumentException;

/** Every setting declared in code, by group. Read values through SettingsRepository. */
final class SettingsCatalogue
{
    /** @var array<string, SettingGroup> */
    private array $groups = [];

    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function register(SettingGroup $group): void
    {
        $this->groups[$group->name()] = $group;
        foreach ($group->definitions() as $definition) {
            $this->definitions[$definition->fullKey()] = $definition;
        }
    }

    public function has(string $fullKey): bool
    {
        return isset($this->definitions[$fullKey]);
    }

    public function definition(string $fullKey): SettingDefinition
    {
        return $this->definitions[$fullKey]
            ?? throw new InvalidArgumentException("Unknown setting [{$fullKey}]. Declare it in a SettingGroup first.");
    }

    /** @return array<string, SettingDefinition> */
    public function definitions(): array
    {
        return $this->definitions;
    }

    /** @return array<string, SettingGroup> */
    public function groups(): array
    {
        return $this->groups;
    }

    public function group(string $name): SettingGroup
    {
        return $this->groups[$name] ?? throw new InvalidArgumentException("Unknown settings group [{$name}].");
    }
}
