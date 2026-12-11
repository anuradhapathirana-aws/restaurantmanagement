<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Inventory → Recipes, **Stop taking stock**: the owner's active recipe is switched off
 * (kept for audit), so its sales take no stock from now on; a dish's `track_stock` goes off with
 * it (F15 D1). Saving a recipe again starts it as the next version.
 */
final class StopRecipe
{
    public function handle(MenuItem|Modifier|StockItem $owner, User $by): void
    {
        DB::transaction(function () use ($owner, $by): void {
            $owner::query()->whereKey($owner->getKey())->lockForUpdate()->first();
            $current = SaveRecipe::activeRecipe($owner);
            if ($current === null) {
                return;
            }
            $current->forceFill(['is_active' => false, 'updated_by' => $by->getKey()])->save();
            if ($owner instanceof MenuItem && $owner->track_stock) {
                $owner->forceFill(['track_stock' => false])->save();
            }

            activity('inventory')->performedOn($current)->causedBy($by)->event('updated')
                ->withProperties(['owner' => SaveRecipe::ownerName($owner), 'version' => $current->version])
                ->log('Recipe of '.SaveRecipe::ownerName($owner).' stopped: its sales take no stock');
        });
    }
}
