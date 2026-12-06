<?php

namespace App\Core\Settings;

use App\Core\Enums\SettingScope;
use App\Models\User;

/**
 * Who may change a setting (configuration-plan §3.1): `settings.manage` is needed.
 * An admin may change any setting at any level. Other holders (managers) only at the
 * outlet and terminal levels, and only in groups marked manager-editable.
 */
final class SettingsAccess
{
    public function __construct(private readonly SettingsCatalogue $catalogue) {}

    public function canManage(User $user): bool
    {
        return $user->can('settings.manage');
    }

    public function canEdit(User $user, SettingDefinition $definition, SettingScope $scope): bool
    {
        if (! $this->canManage($user) || ! $definition->allows($scope)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $scope !== SettingScope::Global && $this->catalogue->group($definition->group)->managerEditable();
    }
}
