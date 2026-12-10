<?php

namespace App\Modules\Inventory\Support;

use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The only writer of stock movements and levels (inventory-plan §2, §8). Call it inside the
 * caller's DB::transaction. It locks the items, then their stock_levels rows sorted by
 * (item, location) so two posts never deadlock, writes one movement per entry, updates the cached
 * level and, for stock coming in at a cost, the weighted average cost:
 *   new_avg = (on_hand_value + qty × cost) / (on_hand_qty + qty), or the cost when on hand ≤ 0.
 * A movement that already exists for the same source, item and type is skipped, so a retried
 * post or deduction does nothing new.
 */
final class StockLedger
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly BusinessDate $businessDate,
    ) {}

    /**
     * @param  list<StockEntry>  $entries
     * @param  bool  $neverBlock  skip the stock check: sales (the POS is never blocked) and a transfer's arrival;
     *                            other documents follow inventory.allow_negative_stock
     * @return list<StockMovement> the movements written (skipped repeats left out)
     *
     * @throws ValidationException when a document would take an item below zero and that is not allowed
     */
    public function post(array $entries, ?User $by, bool $neverBlock = false): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('StockLedger::post must run inside a database transaction.');
        }
        if ($entries === []) {
            return [];
        }

        usort($entries, fn (StockEntry $a, StockEntry $b): int => [$a->stockItemId, $a->stockLocationId] <=> [$b->stockItemId, $b->stockLocationId]);
        $mayGoNegative = $neverBlock || $this->settings->for()->bool('inventory.allow_negative_stock');

        $items = StockItem::query()->with('baseUnit')
            ->whereKey(array_unique(array_map(fn (StockEntry $e): string => $e->stockItemId, $entries)))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $levels = $this->lockLevels($entries);
        $now = now();
        $written = [];

        foreach ($entries as $entry) {
            /** @var StockItem $item */
            $item = $items[$entry->stockItemId] ?? throw new LogicException("Unknown stock item {$entry->stockItemId}.");
            $level = $levels["{$entry->stockItemId}|{$entry->stockLocationId}"];

            $repeat = StockMovement::query()
                ->where('source_type', $entry->source->getMorphClass())->where('source_id', $entry->source->getKey())
                ->where('stock_item_id', $entry->stockItemId)->where('type', $entry->type)->exists();
            if ($repeat) {
                continue;
            }

            $quantity = BigDecimal::of($entry->quantity)->toScale(3, RoundingMode::HalfUp);
            $onHand = BigDecimal::of($level->on_hand);
            $after = $onHand->plus($quantity);
            if (! $mayGoNegative && $quantity->isNegative() && $after->isNegative()) {
                $location = StockLocation::query()->find($entry->stockLocationId);
                throw ValidationException::withMessages(['lines' => sprintf(
                    'Not enough %s at %s: %s %s in stock.',
                    $item->name, $location->name ?? 'this location', self::trim($onHand), $item->baseUnit->code,
                )]);
            }

            $unitCost = $entry->unitCost === null ? BigDecimal::of($item->avg_cost) : BigDecimal::of($entry->unitCost);
            $unitCost = $unitCost->toScale(4, RoundingMode::HalfUp);
            if ($entry->unitCost !== null && $quantity->isPositive()) {
                $this->updateAverageCost($item, $quantity, $unitCost);
            }

            $occurredAt = $entry->occurredAt ?? $now;
            $movement = new StockMovement([
                'stock_item_id' => $entry->stockItemId,
                'stock_location_id' => $entry->stockLocationId,
                'type' => $entry->type,
                'quantity' => (string) $quantity,
                'unit_cost' => (string) $unitCost,
                'total_cost' => (string) $quantity->multipliedBy($unitCost)->toScale(2, RoundingMode::HalfUp),
                'source_type' => $entry->source->getMorphClass(),
                'source_id' => $entry->source->getKey(),
                'department_id' => $entry->departmentId,
                'business_date' => $this->businessDate->of($occurredAt),
                'occurred_at' => $occurredAt,
                'created_by' => $by?->getKey(),
            ]);
            $movement->save();
            $written[] = $movement;

            $level->on_hand = (string) $after;
            if ($level->last_movement_at === null || $occurredAt->greaterThan($level->last_movement_at)) {
                $level->last_movement_at = Carbon::instance($occurredAt);
            }
            $level->save();
        }

        return $written;
    }

    /**
     * Creates any missing level rows, then locks them all in (item, location) order.
     *
     * @param  list<StockEntry>  $entries  sorted
     * @return array<string, StockLevel> keyed "item|location"
     */
    private function lockLevels(array $entries): array
    {
        $pairs = [];
        foreach ($entries as $entry) {
            $pairs["{$entry->stockItemId}|{$entry->stockLocationId}"] = [$entry->stockItemId, $entry->stockLocationId];
        }

        $now = now();
        StockLevel::query()->insertOrIgnore(array_values(array_map(fn (array $p): array => [
            'id' => (string) Str::ulid(),
            'stock_item_id' => $p[0],
            'stock_location_id' => $p[1],
            'on_hand' => '0.000',
            'created_at' => $now,
            'updated_at' => $now,
        ], $pairs)));

        $levels = [];
        foreach ($pairs as $key => [$itemId, $locationId]) {
            $levels[$key] = StockLevel::query()->where('stock_item_id', $itemId)->where('stock_location_id', $locationId)
                ->lockForUpdate()->firstOrFail();
        }

        return $levels;
    }

    /** Weighted average across every location (inventory-plan §7); the item row is already locked. */
    private function updateAverageCost(StockItem $item, BigDecimal $quantity, BigDecimal $unitCost): void
    {
        $onHand = BigDecimal::of((string) (StockLevel::query()->where('stock_item_id', $item->getKey())->sum('on_hand') ?: '0'));
        $average = BigDecimal::of($item->avg_cost);

        $newAverage = $onHand->isLessThanOrEqualTo(0)
            ? $unitCost
            : $onHand->multipliedBy($average)->plus($quantity->multipliedBy($unitCost))
                ->dividedBy($onHand->plus($quantity), 4, RoundingMode::HalfUp);

        $item->avg_cost = (string) $newAverage->toScale(4, RoundingMode::HalfUp);
        $item->last_cost = (string) $unitCost;
        $item->save();
    }

    /** 12.500 → 12.5, 3.000 → 3 */
    public static function trim(BigDecimal|string $quantity): string
    {
        return rtrim(rtrim((string) BigDecimal::of((string) $quantity)->toScale(3), '0'), '.');
    }
}
