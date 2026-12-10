<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancels a transfer request before it is sent; it keeps its number. A sent transfer is received (with 0 for what never came). */
final class CancelStockTransfer
{
    /** @throws ValidationException */
    public function handle(StockTransfer $transfer, User $by): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $by): StockTransfer {
            $transfer = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->getKey());
            if ($transfer->status !== TransferStatus::Requested) {
                throw ValidationException::withMessages(['lines' => "{$transfer->number} is {$transfer->status->getLabel()}, so it can't be cancelled."]);
            }

            $transfer->forceFill(['status' => TransferStatus::Cancelled])->save();
            Audit::document($transfer, $by, 'cancelled', "Transfer {$transfer->number} cancelled");

            return $transfer;
        });
    }
}
