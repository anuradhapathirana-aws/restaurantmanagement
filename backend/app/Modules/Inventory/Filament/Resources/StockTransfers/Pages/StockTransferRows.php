<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers\Pages;

use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use App\Modules\Inventory\Support\StockLedger;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;

/**
 * Turns a transfer's lines into the form's rows and back, and builds the Send / Receive pop-up
 * where each line's quantity is confirmed.
 */
final class StockTransferRows
{
    /** @return list<array<string, mixed>> */
    public static function fromRecord(StockTransfer $transfer): array
    {
        return $transfer->lines()->orderBy('id')->get()->map(fn (StockTransferLine $line): array => [
            'stock_item_id' => $line->stock_item_id,
            'stock_item_unit_id' => $line->stock_item_unit_id,
            'qty_requested' => $line->qty_requested === null ? null : StockLedger::trim($line->qty_requested),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{from_location_id: string, to_location_id: string, note: ?string, lines: list<array{stock_item_id: string, stock_item_unit_id: ?string, qty_requested: string}>}
     */
    public static function toAction(array $data): array
    {
        return [
            'from_location_id' => (string) ($data['from_location_id'] ?? ''),
            'to_location_id' => (string) ($data['to_location_id'] ?? ''),
            'note' => StockDocumentForm::blank($data['note'] ?? null),
            'lines' => array_values(array_map(fn (array $row): array => [
                'stock_item_id' => (string) ($row['stock_item_id'] ?? ''),
                'stock_item_unit_id' => StockDocumentForm::blank($row['stock_item_unit_id'] ?? null),
                'qty_requested' => (string) ($row['qty_requested'] ?? ''),
            ], (array) ($data['lines'] ?? []))),
        ];
    }

    /**
     * The pop-up's rows: each line with what came before ($shown) and the quantity to confirm
     * ($confirm), filled with $shown.
     *
     * @return list<array{id: string, item: string, shown: string, qty: ?string}>
     */
    public static function confirmRows(StockTransfer $transfer, string $shown): array
    {
        return $transfer->lines()->with(['stockItem.baseUnit', 'pack'])->orderBy('id')->get()->map(fn (StockTransferLine $line): array => [
            'id' => (string) $line->getKey(),
            'item' => $line->stockItem->name,
            'shown' => StockDocumentForm::lineQuantity($line, $shown),
            'qty' => $line->getAttribute($shown) === null ? null : StockLedger::trim((string) $line->getAttribute($shown)),
        ])->values()->all();
    }

    /** One row per line: the item, what came before, and the quantity to confirm (in the line's pack). */
    public static function confirmRepeater(string $shownLabel, string $confirmLabel): Repeater
    {
        return Repeater::make('lines')
            ->hiddenLabel()
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->table([
                TableColumn::make('Item'),
                TableColumn::make($shownLabel)->width('14rem'),
                TableColumn::make($confirmLabel)->width('9rem'),
            ])
            ->schema([
                Hidden::make('id'),
                Text::make(fn (Get $get): string => (string) $get('item'))->weight(FontWeight::Medium),
                Text::make(fn (Get $get): string => (string) $get('shown'))->color('gray'),
                TextInput::make('qty')->hiddenLabel()->required()->numeric()->minValue(0),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data  the pop-up's data
     * @return array<string, string> qty per line id
     */
    public static function confirmed(array $data): array
    {
        $quantities = [];
        foreach ((array) ($data['lines'] ?? []) as $row) {
            $quantities[(string) $row['id']] = (string) ($row['qty'] ?? '');
        }

        return $quantities;
    }
}
