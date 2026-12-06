<?php

namespace App\Core\Models;

use App\Core\Enums\CatalogKind;

/** Bumped by every change of its kind, so a terminal's stale cache is detected. */
class CatalogVersion extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => CatalogKind::class,
            'version' => 'integer',
            'changed_at' => 'datetime',
        ];
    }
}
