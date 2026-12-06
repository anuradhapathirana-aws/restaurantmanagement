<?php

namespace App\Core\Catalog\Actions;

use App\Core\Enums\CatalogKind;
use App\Core\Models\CatalogVersion;
use App\Core\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bump the menu, settings or tables version of one outlet, or of every outlet.
 * Call it inside the transaction that makes the change, so the version and the
 * change commit together.
 */
final class BumpCatalogVersion
{
    /**
     * @param  string|null  $outletId  null = every outlet (an installation-wide change)
     * @return array<string, int> the new version per outlet id
     */
    public function handle(CatalogKind $kind, ?string $outletId = null): array
    {
        $outletIds = $outletId !== null ? [$outletId] : Outlet::query()->pluck('id')->all();
        if ($outletIds === []) {
            return [];
        }

        $now = now();

        return DB::transaction(function () use ($kind, $outletIds, $now): array {
            CatalogVersion::query()->insertOrIgnore(array_map(fn (string $id): array => [
                'id' => (string) Str::ulid(),
                'outlet_id' => $id,
                'kind' => $kind->value,
                'version' => 0,
                'changed_at' => $now,
            ], $outletIds));

            CatalogVersion::query()
                ->whereIn('outlet_id', $outletIds)
                ->where('kind', $kind)
                ->update(['version' => DB::raw('version + 1'), 'changed_at' => $now]);

            return CatalogVersion::query()
                ->whereIn('outlet_id', $outletIds)
                ->where('kind', $kind)
                ->pluck('version', 'outlet_id')
                ->map(fn (mixed $version): int => (int) $version)
                ->all();
        });
    }
}
