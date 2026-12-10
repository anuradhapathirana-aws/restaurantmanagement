<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancels a draft GRN; it keeps its number. A posted GRN is never cancelled (a supplier return comes later). */
final class CancelGoodsReceipt
{
    /** @throws ValidationException */
    public function handle(GoodsReceipt $receipt, User $by): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $by): GoodsReceipt {
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->getKey());
            if ($receipt->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$receipt->number} is {$receipt->status->getLabel()}, so it can't be cancelled."]);
            }

            $receipt->forceFill(['status' => StockDocStatus::Cancelled])->save();
            Audit::document($receipt, $by, 'cancelled', "Goods received {$receipt->number} cancelled");

            return $receipt;
        });
    }
}
