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
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a requested transfer (inventory-plan §5): the sender confirms what actually goes (0 for
 * an item they can't send), and each line sent writes `transfer_out` at the source, at the
 * average cost. The stock is then on its way until ReceiveStockTransfer.
 */
final class SendStockTransfer
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, string|int|float|null>  $sent  qty sent per line id, in the line's pack; a line left out sends what was asked
     *
     * @throws ValidationException
     */
    public function handle(StockTransfer $transfer, array $sent, User $by): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $sent, $by): StockTransfer {
            $transfer = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->getKey());
            if ($transfer->status !== TransferStatus::Requested) {
                throw ValidationException::withMessages(['lines' => "{$transfer->number} is {$transfer->status->getLabel()}, so it can't be sent."]);
            }

            $entries = [];
            $anything = false;
            foreach ($transfer->lines()->with('stockItem')->get()->values() as $i => $line) {
                /** @var StockTransferLine $line */
                $value = array_key_exists($line->getKey(), $sent) ? $sent[$line->getKey()] : $line->qty_requested;
                $qty = DocumentLine::money(trim((string) $value) === '' ? '0' : $value, $i + 1, 'quantity sent', 3);
                $line->forceFill(['qty_sent' => (string) $qty])->save();
                if ($qty->isZero()) {
                    continue;
                }
                $anything = true;
                $entries[] = new StockEntry(
                    $line->stock_item_id,
                    $transfer->from_location_id,
                    StockMovementType::TransferOut,
                    (string) $qty->multipliedBy(DocumentLine::factor($line->stockItem, $line->stock_item_unit_id, $i + 1))->negated()->toScale(3, RoundingMode::HalfUp),
                    $line,
                );
            }
            if (! $anything) {
                throw ValidationException::withMessages(['lines' => 'Send at least one item, or cancel the transfer.']);
            }

            $this->ledger->post($entries, $by);
            $transfer->forceFill(['status' => TransferStatus::Sent, 'sent_by' => $by->getKey(), 'sent_at' => now()])->save();
            Audit::document($transfer, $by, 'sent', "Transfer {$transfer->number} sent");

            return $transfer;
        });
    }
}
