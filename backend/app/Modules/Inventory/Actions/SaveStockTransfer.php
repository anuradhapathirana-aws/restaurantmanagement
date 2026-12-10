<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Transfers: a transfer request and its lines (inventory-plan §5), editable
 * until it is sent. The number (TRF-000123) is taken when it is first saved. Nothing moves until
 * SendStockTransfer.
 */
final class SaveStockTransfer
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /**
     * @param  array{
     *     from_location_id: string, to_location_id: string, note?: string|null,
     *     lines: list<array{stock_item_id: string, stock_item_unit_id?: string|null, qty_requested: string|int|float}>,
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(?StockTransfer $transfer, array $data, User $by): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $data, $by): StockTransfer {
            $transfer = $transfer === null ? new StockTransfer : StockTransfer::query()->lockForUpdate()->findOrFail($transfer->getKey());
            if ($transfer->exists && $transfer->status !== TransferStatus::Requested) {
                throw ValidationException::withMessages(['lines' => "{$transfer->number} is {$transfer->status->getLabel()}, so it can't be changed."]);
            }

            $from = StockLocation::query()->find($data['from_location_id']);
            if ($from === null || ! $from->is_active) {
                throw ValidationException::withMessages(['from_location_id' => 'Choose an active stock location.']);
            }
            $to = StockLocation::query()->find($data['to_location_id']);
            if ($to === null || ! $to->is_active) {
                throw ValidationException::withMessages(['to_location_id' => 'Choose an active stock location.']);
            }
            if ($from->is($to)) {
                throw ValidationException::withMessages(['to_location_id' => 'Stock can\'t be transferred to the location it comes from.']);
            }

            DocumentLine::requireSome($data['lines']);
            $lines = [];
            foreach ($data['lines'] as $i => $row) {
                $item = DocumentLine::item(self::blank($row['stock_item_id']), $i + 1);
                $packId = self::blank($row['stock_item_unit_id'] ?? null);
                DocumentLine::factor($item, $packId, $i + 1);
                $lines[] = [
                    'stock_item_id' => $item->getKey(),
                    'stock_item_unit_id' => $packId,
                    'qty_requested' => (string) DocumentLine::quantity($row['qty_requested'], $i + 1),
                ];
            }

            $isNew = ! $transfer->exists;
            $transfer->fill([
                'from_location_id' => $from->getKey(),
                'to_location_id' => $to->getKey(),
                'note' => self::blank($data['note'] ?? null),
            ]);
            if ($isNew) {
                $transfer->number = $this->numbers->handle(DocumentType::StockTransfer);
                $transfer->status = TransferStatus::Requested;
                $transfer->requested_by = $by->getKey();
            }
            $old = array_intersect_key($transfer->getOriginal(), $transfer->getDirty());
            $transfer->save();

            $transfer->lines()->delete();
            foreach ($lines as $line) {
                $transfer->lines()->create($line);
            }

            Audit::saved($transfer, $by, $isNew, $old, "Transfer {$transfer->number}");

            return $transfer;
        });
    }

    private static function blank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
