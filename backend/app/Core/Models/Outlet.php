<?php

namespace App\Core\Models;

use App\Core\Enums\OutletKind;
use Database\Factories\Core\OutletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A selling point inside one hotel (main restaurant, pool bar, room service).
 * Not a tenant: all outlets share one database and one menu.
 *
 * @property string|null $default_stock_location_id Inventory (F14): where sales take stock when their station has no stock location
 */
class Outlet extends BaseModel
{
    /** @use HasFactory<OutletFactory> */
    use HasFactory;

    /** Same defaults as the migration, so a new model is right before it is reloaded. */
    protected $attributes = ['is_active' => true, 'sort' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => OutletKind::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<OutletOrderType, $this> */
    public function orderTypes(): HasMany
    {
        return $this->hasMany(OutletOrderType::class)->orderBy('sort');
    }

    /** @return HasMany<Terminal, $this> */
    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    /** @return HasMany<Printer, $this> */
    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }

    /** @return HasMany<CatalogVersion, $this> */
    public function catalogVersions(): HasMany
    {
        return $this->hasMany(CatalogVersion::class);
    }

    protected static function newFactory(): OutletFactory
    {
        return OutletFactory::new();
    }
}
