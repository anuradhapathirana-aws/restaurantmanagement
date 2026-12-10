<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancels a count that is still being counted or reviewed; nothing moves and it keeps its number. */
final class CancelStockCount
{
    /** @throws ValidationException */
    public function handle(StockCount $count, User $by): StockCount
    {
        return DB::transaction(function () use ($count, $by): StockCount {
            $count = StockCount::query()->lockForUpdate()->findOrFail($count->getKey());
            if (! in_array($count->status, [CountStatus::Counting, CountStatus::Review], true)) {
                throw ValidationException::withMessages(['lines' => "{$count->number} is {$count->status->getLabel()}, so it can't be cancelled."]);
            }

            $count->forceFill(['status' => CountStatus::Cancelled])->save();
            Audit::document($count, $by, 'cancelled', "Stock count {$count->number} cancelled");

            return $count;
        });
    }
}
