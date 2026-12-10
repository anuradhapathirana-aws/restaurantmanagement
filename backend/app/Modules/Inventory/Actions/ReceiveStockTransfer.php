<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receives a sent transfer (inventory-plan §5): the receiver confirms what arrived. Each line
 * writes `transfer_in` for what was sent at the target, and `transfer_variance` for any
 * difference (received − sent), so the target ends with what it counted and the gap shows on
 * the reports. Arrival never checks stock: what is in the room is a fact.
 */
final class ReceiveStockTransfer
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, string|int|float|null>  $received  qty received per line id, in the line's pack; a line left out received what was sent
     *
     * @throws ValidationException
     */
    public function handle(StockTransfer $transfer, array $received, User $by): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $received, $by): StockTransfer {
            $transfer = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->getKey());
            if ($transfer->status !== TransferStatus::Sent) {
                throw ValidationException::withMessages(['lines' => "{$transfer->number} is {$transfer->status->getLabel()}, so it can't be received."]);
            }

            $entries = [];
            foreach ($transfer->lines()->with('stockItem')->get()->values() as $i => $line) {
                /** @var StockTransferLine $line */
                $sent = BigDecimal::of($line->qty_sent ?? '0');
                $value = array_key_exists($line->getKey(), $received) ? $received[$line->getKey()] : (string) $sent;
                $qty = DocumentLine::money(trim((string) $value) === '' ? '0' : $value, $i + 1, 'quantity received', 3);
                $line->forceFill(['qty_received' => (string) $qty])->save();

                $factor = DocumentLine::factor($line->stockItem, $line->stock_item_unit_id, $i + 1);
                if ($sent->isPositive()) {
                    $entries[] = new StockEntry($line->stock_item_id, $transfer->to_location_id, StockMovementType::TransferIn,
                        (string) $sent->multipliedBy($factor)->toScale(3, RoundingMode::HalfUp), $line);
                }
                $difference = $qty->minus($sent);
                if (! $difference->isZero()) {
                    $entries[] = new StockEntry($line->stock_item_id, $transfer->to_location_id, StockMovementType::TransferVariance,
                        (string) $difference->multipliedBy($factor)->toScale(3, RoundingMode::HalfUp), $line);
                }
            }

            $this->ledger->post($entries, $by, neverBlock: true);
            $transfer->forceFill(['status' => TransferStatus::Received, 'received_by' => $by->getKey(), 'received_at' => now()])->save();
            Audit::document($transfer, $by, 'received', "Transfer {$transfer->number} received");

            return $transfer;
        });
    }
}
