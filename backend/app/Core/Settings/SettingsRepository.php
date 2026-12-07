<?php

namespace App\Core\Settings;

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Setting;
use App\Core\Models\Terminal;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The only way to read settings. Example:
 *   $settings->for($terminal)->money('cashup.opening_float_default')
 *
 * Stored values are cached per target and settings version; any change bumps the
 * version, so an old cache entry is simply never read again.
 */
final class SettingsRepository
{
    public function __construct(
        private readonly SettingsCatalogue $catalogue,
        private readonly CatalogVersions $versions,
        private readonly Cache $cache,
    ) {}

    public function for(Terminal|Outlet|null $target = null): ResolvedSettings
    {
        if ($target === null) {
            return new ResolvedSettings($this->catalogue, $this->stored(null, null));
        }

        [$outletId, $terminalId] = $target instanceof Terminal
            ? [(string) $target->outlet_id, (string) $target->getKey()]
            : [(string) $target->getKey(), null];

        $version = $this->versions->version($outletId, CatalogKind::Settings);
        $cacheKey = "settings:outlet:{$outletId}:".($terminalId !== null ? "terminal:{$terminalId}:" : '')."v{$version}";

        $stored = $this->cache->remember($cacheKey, now()->addDay(), fn (): array => $this->stored($outletId, $terminalId));

        return new ResolvedSettings($this->catalogue, $stored, $version);
    }

    /**
     * @return array<string, array<string, mixed>> scope value => [full key => value]
     */
    private function stored(?string $outletId, ?string $terminalId): array
    {
        $rows = Setting::query()
            ->where(function ($query) use ($outletId, $terminalId): void {
                $query->where('scope', SettingScope::Global);
                if ($outletId !== null) {
                    $query->orWhere(fn ($q) => $q->where('scope', SettingScope::Outlet)->where('scope_ref', $outletId));
                }
                if ($terminalId !== null) {
                    $query->orWhere(fn ($q) => $q->where('scope', SettingScope::Terminal)->where('scope_ref', $terminalId));
                }
            })
            ->get(['scope', 'group', 'key', 'value']);

        $stored = [];
        foreach ($rows as $row) {
            $stored[$row->scope->value]["{$row->group}.{$row->key}"] = $row->value;
        }

        return $stored;
    }
}
