<?php

namespace App\Core\Catalog;

use App\Core\Enums\CatalogKind;
use App\Core\Models\CatalogVersion;

/** Reads the menu / settings / tables versions of an outlet. */
final class CatalogVersions
{
    public function version(string $outletId, CatalogKind $kind): int
    {
        return (int) CatalogVersion::query()
            ->where('outlet_id', $outletId)
            ->where('kind', $kind)
            ->value('version');
    }

    /** @return array<string, int> e.g. ['menu' => 42, 'settings' => 17, 'tables' => 3] */
    public function forOutlet(string $outletId): array
    {
        $stored = CatalogVersion::query()->where('outlet_id', $outletId)->pluck('version', 'kind');

        $versions = [];
        foreach (CatalogKind::cases() as $kind) {
            $versions[$kind->value] = (int) ($stored[$kind->value] ?? 0);
        }

        return $versions;
    }
}
