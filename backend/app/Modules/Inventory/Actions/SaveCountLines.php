<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Support\DocumentLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves what was counted (in each item's base unit) while a count is open. A line left empty is
 * not counted yet; 0 means none were found. Each changed line remembers who counted it.
 */
final class SaveCountLines
{
    /**
     * @param  array<string, string|int|float|null>  $counted  per line id
     *
     * @throws ValidationException
     */
    public function handle(StockCount $count, array $counted, User $by): StockCount
    {
        return DB::transaction(function () use ($count, $counted, $by): StockCount {
            $count = StockCount::query()->lockForUpdate()->findOrFail($count->getKey());
            if ($count->status !== CountStatus::Counting) {
                throw ValidationException::withMessages(['lines' => "{$count->number} is {$count->status->getLabel()}, so its counts can't change."]);
            }

            foreach ($count->lines()->with('stockItem')->get()->sortBy('stockItem.name')->values() as $i => $line) {
                /** @var StockCountLine $line */
                if (! array_key_exists($line->getKey(), $counted)) {
                    continue;
                }
                $value = trim((string) $counted[$line->getKey()]);
                $qty = $value === '' ? null : (string) DocumentLine::money($value, $i + 1, 'count', 3);
                if ($qty !== $line->counted_qty) {
                    $line->forceFill(['counted_qty' => $qty, 'counted_by' => $qty === null ? null : $by->getKey()])->save();
                }
            }

            return $count;
        });
    }
}
