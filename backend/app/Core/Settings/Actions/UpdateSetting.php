<?php

namespace App\Core\Settings\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\SettingScope;
use App\Core\Models\Setting;
use App\Core\Settings\Events\SettingsChanged;
use App\Core\Settings\SettingsCatalogue;
use App\Core\Settings\SettingTarget;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save one setting at one scope: validate → check the scope → save → audit →
 * bump the settings version → broadcast SettingsChanged after commit.
 * Who may do this is checked by the caller (permission settings.manage).
 */
final class UpdateSetting
{
    public function __construct(
        private readonly SettingsCatalogue $catalogue,
        private readonly BumpCatalogVersion $bumpVersion,
    ) {}

    /** @throws ValidationException */
    public function handle(
        string $fullKey,
        mixed $value,
        SettingScope $scope = SettingScope::Global,
        ?string $scopeRef = null,
        ?User $by = null,
        ChangeOrigin $origin = ChangeOrigin::Edge,
    ): Setting {
        $definition = $this->catalogue->definition($fullKey);
        if (! $definition->allows($scope)) {
            throw ValidationException::withMessages([
                'scope' => "{$definition->label} can't be set for one {$scope->getLabel()}.",
            ]);
        }

        $target = SettingTarget::resolve($scope, $scopeRef);
        $value = $definition->normalize($value);

        return DB::transaction(function () use ($definition, $target, $value, $by, $origin): Setting {
            $setting = Setting::query()
                ->where('scope', $target->scope)
                ->where('scope_ref', $target->ref)
                ->where('group', $definition->group)
                ->where('key', $definition->key)
                ->lockForUpdate()
                ->first();

            $old = $setting?->value;

            $setting ??= new Setting([
                'scope' => $target->scope,
                'scope_ref' => $target->ref,
                'group' => $definition->group,
                'key' => $definition->key,
            ]);
            $setting->fill(['value' => $value, 'updated_by' => $by?->getKey(), 'origin' => $origin])->save();

            activity('settings')
                ->performedOn($setting)
                ->causedBy($by)
                ->event('updated')
                ->withProperties([
                    'key' => $definition->fullKey(),
                    'scope' => $target->scope->value,
                    'scope_ref' => $target->ref,
                    'old' => $old,
                    'new' => $value,
                    'origin' => $origin->value,
                ])
                ->log('Setting changed');

            foreach ($this->bumpVersion->handle(CatalogKind::Settings, $target->outletId) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }

            return $setting;
        });
    }
}
