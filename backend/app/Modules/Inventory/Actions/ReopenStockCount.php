<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** "Back to counting": a count in review goes back to counting, e.g. to recount a big difference. The snapshot stays. */
final class ReopenStockCount
{
    /** @throws ValidationException */
    public function handle(StockCount $count, User $by): StockCount
    {
        return DB::transaction(function () use ($count, $by): StockCount {
            $count = StockCount::query()->lockForUpdate()->findOrFail($count->getKey());
            if ($count->status !== CountStatus::Review) {
                throw ValidationException::withMessages(['lines' => "{$count->number} is {$count->status->getLabel()}, so it can't go back to counting."]);
            }

            $count->lines()->update(['variance_qty' => null, 'variance_cost' => null]);
            $count->forceFill(['status' => CountStatus::Counting])->save();
            Audit::document($count, $by, 'reopened', "Stock count {$count->number} back to counting");

            return $count;
        });
    }
}
