<?php

namespace App\Core\Settings;

use App\Core\Enums\SettingScope;

/**
 * A group of settings (one tab in Admin → POS settings). Core groups are registered by
 * CoreServiceProvider; an optional module registers its own group in its ServiceProvider,
 * so a module that is off brings no settings.
 */
abstract class SettingGroup
{
    /** @var list<SettingDefinition>|null */
    private ?array $definitions = null;

    abstract public function name(): string;

    abstract public function label(): string;

    /** @return list<SettingDefinition> */
    abstract protected function settings(): array;

    /** Managers may change this group at the outlet and terminal scopes (configuration-plan §3.1). */
    public function managerEditable(): bool
    {
        return false;
    }

    /** @return list<SettingDefinition> */
    public function definitions(): array
    {
        return $this->definitions ??= $this->settings();
    }

    /**
     * @param  list<SettingScope>  $scopes
     */
    protected function define(string $key, SettingType $type, mixed $default, array $scopes, string $label, mixed ...$more): SettingDefinition
    {
        return new SettingDefinition($this->name(), $key, $type, $default, $scopes, $label, ...$more);
    }

    /** @return list<SettingScope> */
    protected static function g(): array
    {
        return [SettingScope::Global];
    }

    /** @return list<SettingScope> */
    protected static function go(): array
    {
        return [SettingScope::Global, SettingScope::Outlet];
    }

    /** @return list<SettingScope> */
    protected static function got(): array
    {
        return [SettingScope::Global, SettingScope::Outlet, SettingScope::Terminal];
    }

    /** @return list<SettingScope> */
    protected static function gt(): array
    {
        return [SettingScope::Global, SettingScope::Terminal];
    }

    /** @return list<SettingScope> */
    protected static function ot(): array
    {
        return [SettingScope::Outlet, SettingScope::Terminal];
    }

    /** @return list<SettingScope> */
    protected static function t(): array
    {
        return [SettingScope::Terminal];
    }
}
