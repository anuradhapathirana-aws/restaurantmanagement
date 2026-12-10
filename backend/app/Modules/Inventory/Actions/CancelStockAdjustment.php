<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancels a draft adjustment; it keeps its number. A posted one is fixed with a new correction. */
final class CancelStockAdjustment
{
    /** @throws ValidationException */
    public function handle(StockAdjustment $adjustment, User $by): StockAdjustment
    {
        return DB::transaction(function () use ($adjustment, $by): StockAdjustment {
            $adjustment = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->getKey());
            if ($adjustment->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$adjustment->number} is {$adjustment->status->getLabel()}, so it can't be cancelled."]);
            }

            $adjustment->forceFill(['status' => StockDocStatus::Cancelled])->save();
            Audit::document($adjustment, $by, 'cancelled', "{$adjustment->type->getLabel()} {$adjustment->number} cancelled");

            return $adjustment;
        });
    }
}
