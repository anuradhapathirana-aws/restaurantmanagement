<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptLine;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft GRN (inventory-plan §5, §7): one `purchase` movement per line at the receiving
 * location, costed at the line total ÷ base quantity (plus the line's tax when
 * inventory.purchase_tax_in_cost is on), which updates the item's average and last cost.
 * Posting twice does nothing new.
 */
final class PostGoodsReceipt
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly SettingsRepository $settings,
    ) {}

    /** @throws ValidationException */
    public function handle(GoodsReceipt $receipt, User $by): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $by): GoodsReceipt {
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->getKey());
            if ($receipt->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$receipt->number} is {$receipt->status->getLabel()}, so it can't be posted."]);
            }

            $taxInCost = $this->settings->for()->bool('inventory.purchase_tax_in_cost');
            $lines = $receipt->lines()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
            }

            $this->ledger->post($lines->map(function (GoodsReceiptLine $line) use ($receipt, $taxInCost): StockEntry {
                $cost = BigDecimal::of($line->line_total)->plus($taxInCost ? $line->tax_amount : '0');

                return new StockEntry(
                    $line->stock_item_id,
                    $receipt->stock_location_id,
                    StockMovementType::Purchase,
                    $line->base_qty,
                    $line,
                    unitCost: (string) $cost->dividedBy($line->base_qty, 4, RoundingMode::HalfUp),
                );
            })->values()->all(), $by);

            $receipt->forceFill(['status' => StockDocStatus::Posted, 'posted_by' => $by->getKey(), 'posted_at' => now()])->save();
            Audit::document($receipt, $by, 'posted', "Goods received {$receipt->number} posted");

            return $receipt;
        });
    }
}
