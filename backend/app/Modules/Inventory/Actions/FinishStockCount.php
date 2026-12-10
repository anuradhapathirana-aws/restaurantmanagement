<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Support\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Finish counting": every line must be counted (0 for none found). Works out each difference
 * (counted − expected at the snapshot) and its value at the item's average cost, and puts the
 * count in review. ReopenStockCount takes it back to counting.
 */
final class FinishStockCount
{
    /** @throws ValidationException */
    public function handle(StockCount $count, User $by): StockCount
    {
        return DB::transaction(function () use ($count, $by): StockCount {
            $count = StockCount::query()->lockForUpdate()->findOrFail($count->getKey());
            if ($count->status !== CountStatus::Counting) {
                throw ValidationException::withMessages(['lines' => "{$count->number} is {$count->status->getLabel()}, so counting can't finish."]);
            }

            $lines = $count->lines()->with('stockItem')->get();
            $missing = $lines->whereNull('counted_qty')->count();
            if ($missing > 0) {
                throw ValidationException::withMessages(['lines' => "Count every item first: {$missing} ".($missing === 1 ? 'is' : 'are').' not counted. Enter 0 where none were found.']);
            }

            foreach ($lines as $line) {
                /** @var StockCountLine $line */
                $variance = BigDecimal::of((string) $line->counted_qty)->minus($line->expected_qty);
                $line->forceFill([
                    'variance_qty' => (string) $variance,
                    'variance_cost' => (string) $variance->multipliedBy($line->stockItem->avg_cost)->toScale(2, RoundingMode::HalfUp),
                ])->save();
            }

            $count->forceFill(['status' => CountStatus::Review])->save();
            Audit::document($count, $by, 'finished', "Stock count {$count->number} counted");

            return $count;
        });
    }
}
