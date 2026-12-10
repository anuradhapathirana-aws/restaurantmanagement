<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Inventory\Enums\CountScope;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Stock counts → "Start a count" (inventory-plan §5): takes a snapshot of what
 * the ledger says is at the location now, one line per item, and numbers the count (CNT-000123).
 * - Whole location: every active item stocked there, or with stock there.
 * - One category: those of them in the category or one of its sub-categories.
 * - Chosen items: the items picked.
 * A blind count hides the expected quantities from whoever counts.
 */
final class StartStockCount
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /**
     * @param  array{stock_location_id: string, scope: string|CountScope, stock_category_id?: string|null, stock_item_ids?: list<string>, blind?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(array $data, User $by): StockCount
    {
        return DB::transaction(function () use ($data, $by): StockCount {
            $location = StockLocation::query()->find($data['stock_location_id']);
            if ($location === null || ! $location->is_active) {
                throw ValidationException::withMessages(['stock_location_id' => 'Choose an active stock location.']);
            }

            $scope = $data['scope'] instanceof CountScope ? $data['scope'] : CountScope::from($data['scope']);
            $categoryId = null;
            $items = StockItem::query()->where('is_active', true);

            if ($scope === CountScope::Selected) {
                $ids = array_values(array_filter($data['stock_item_ids'] ?? []));
                if ($ids === []) {
                    throw ValidationException::withMessages(['stock_item_ids' => 'Choose the items to count.']);
                }
                $items->whereKey($ids);
            } else {
                $items->where(fn (Builder $q): Builder => $q
                    ->whereHas('locationSettings', fn (Builder $s): Builder => $s->where('stock_location_id', $location->getKey())->where('is_stocked', true))
                    ->orWhereHas('levels', fn (Builder $l): Builder => $l->where('stock_location_id', $location->getKey())->where('on_hand', '!=', 0)));
            }

            if ($scope === CountScope::Category) {
                $category = StockCategory::query()->find($data['stock_category_id'] ?? null);
                if ($category === null) {
                    throw ValidationException::withMessages(['stock_category_id' => 'Choose the category to count.']);
                }
                $categoryId = $category->getKey();
                $items->whereIn('stock_category_id', StockCategory::query()->where('parent_id', $categoryId)->pluck('id')->push($categoryId));
            }

            $itemIds = $items->orderBy('name')->pluck('id');
            if ($itemIds->isEmpty()) {
                throw ValidationException::withMessages(['scope' => "Nothing to count: no items are stocked at {$location->name} for this choice."]);
            }

            $count = new StockCount;
            $count->forceFill([
                'number' => $this->numbers->handle(DocumentType::StockCount),
                'stock_location_id' => $location->getKey(),
                'scope' => $scope,
                'stock_category_id' => $categoryId,
                'blind' => (bool) ($data['blind'] ?? false),
                'status' => CountStatus::Counting,
                'snapshot_at' => now(),
                'created_by' => $by->getKey(),
            ])->save();

            $onHand = StockLevel::query()->where('stock_location_id', $location->getKey())->whereIn('stock_item_id', $itemIds)->pluck('on_hand', 'stock_item_id');
            foreach ($itemIds as $itemId) {
                $count->lines()->create(['stock_item_id' => $itemId, 'expected_qty' => (string) ($onHand[$itemId] ?? '0.000')]);
            }

            Audit::document($count, $by, 'created', "Stock count {$count->number} started at {$location->name} ({$itemIds->count()} items)");

            return $count;
        });
    }
}
