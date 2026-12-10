<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\OrderType;
use App\Core\Models\BaseModel;
use App\Modules\Menu\Enums\MenuItemKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dish, drink or bought-in item. `code` is the 3-digit PLU (spec §2.3); `barcode` is optional.
 *
 * @property string $menu_category_id
 * @property string $code
 * @property string $name
 * @property string|null $ticket_name
 * @property MenuItemKind $kind
 * @property string|null $barcode
 * @property string $base_price
 * @property string|null $cost_price
 * @property string $tax_rate_id
 * @property bool $track_stock Inventory: each sale takes stock through the item's recipe (F14: bought-in items)
 * @property bool $is_active
 */
class MenuItem extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MenuItemKind::class,
            'base_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /** @return BelongsTo<TaxRate, $this> */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    /** @return HasMany<MenuItemOutlet, $this> */
    public function outlets(): HasMany
    {
        return $this->hasMany(MenuItemOutlet::class);
    }

    /** @return HasMany<MenuItemPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(MenuItemPrice::class);
    }

    /**
     * The price for an order type at an outlet: (outlet + type), then (type), then (outlet),
     * then the base price (database-plan §5.4). Reads the loaded `prices`. No outlet: the
     * order type's price for every outlet.
     */
    public function priceFor(?string $outletId, OrderType $type): string
    {
        $find = fn (?string $outlet, ?OrderType $orderType): ?string => $this->prices
            ->first(fn (MenuItemPrice $p): bool => $p->outlet_id === $outlet && $p->order_type === $orderType)?->price;

        return $find($outletId, $type) ?? $find(null, $type) ?? $find($outletId, null) ?? $this->base_price;
    }

    /** @return BelongsToMany<ModifierGroup, $this> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class)->withPivot('sort')->orderByPivot('sort');
    }
}
