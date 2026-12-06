<?php

namespace App\Core\Settings\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\SettingScope;
use App\Core\Models\Setting;
use App\Core\Settings\Events\SettingsChanged;
use App\Core\Settings\SettingsCatalogue;
use App\Core\Settings\SettingTarget;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** "Reset to inherited": remove the value stored at one scope, so the level above applies again. */
final class ResetSetting
{
    public function __construct(
        private readonly SettingsCatalogue $catalogue,
        private readonly BumpCatalogVersion $bumpVersion,
    ) {}

    public function handle(string $fullKey, SettingScope $scope = SettingScope::Global, ?string $scopeRef = null, ?User $by = null): void
    {
        $definition = $this->catalogue->definition($fullKey);
        $target = SettingTarget::resolve($scope, $scopeRef);

        DB::transaction(function () use ($definition, $target, $by): void {
            $setting = Setting::query()
                ->where('scope', $target->scope)
                ->where('scope_ref', $target->ref)
                ->where('group', $definition->group)
                ->where('key', $definition->key)
                ->lockForUpdate()
                ->first();

            if ($setting === null) {
                return;
            }

            $setting->delete();

            activity('settings')
                ->performedOn($setting)
                ->causedBy($by)
                ->event('deleted')
                ->withProperties([
                    'key' => $definition->fullKey(),
                    'scope' => $target->scope->value,
                    'scope_ref' => $target->ref,
                    'old' => $setting->value,
                ])
                ->log('Setting reset to inherited');

            foreach ($this->bumpVersion->handle(CatalogKind::Settings, $target->outletId) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }
        });
    }
}
