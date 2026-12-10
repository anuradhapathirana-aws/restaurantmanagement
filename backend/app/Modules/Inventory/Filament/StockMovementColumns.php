<?php

namespace App\Modules\Inventory\Filament;

use App\Modules\Inventory\Models\GoodsReceiptLine;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransferLine;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Orders\Models\OrderLine;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Columns shared by the stock card and the waste and issues report: one row of the stock ledger. */
final class StockMovementColumns
{
    /**
     * Loads what the columns show: the item, the location, who did it and the document behind each row.
     *
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public static function eagerLoad(Builder $query): Builder
    {
        return $query->with([
            'stockItem.baseUnit', 'location', 'department', 'createdBy',
            'source' => fn (MorphTo $morph) => $morph->morphWith([
                GoodsReceiptLine::class => ['goodsReceipt:id,number'],
                StockAdjustmentLine::class => ['adjustment:id,number'],
                StockTransferLine::class => ['transfer:id,number'],
                StockCountLine::class => ['stockCount:id,number'],
                OrderLine::class => ['order:id,number'],
            ]),
        ]);
    }

    /** The number of the document the movement came from: GRN-…, ADJ-…, TRF-…, CNT-… or the order's. */
    public static function documentNumber(StockMovement $movement): ?string
    {
        $source = $movement->source;

        return match (true) {
            $source instanceof GoodsReceiptLine => $source->goodsReceipt?->number,
            $source instanceof StockAdjustmentLine => $source->adjustment?->number,
            $source instanceof StockTransferLine => $source->transfer?->number,
            $source instanceof StockCountLine => $source->stockCount?->number,
            $source instanceof OrderLine => $source->order?->number,
            default => null,
        };
    }

    public static function when(): TextColumn
    {
        return TextColumn::make('occurred_at')
            ->label('When')
            ->dateTime('j M Y, H:i')
            ->description(fn (StockMovement $record): string => 'Business day '.$record->business_date->format('j M'))
            ->sortable();
    }

    public static function type(): TextColumn
    {
        return TextColumn::make('type')
            ->label('What')
            ->badge()
            ->description(fn (StockMovement $record): ?string => self::documentNumber($record));
    }

    public static function location(): TextColumn
    {
        return TextColumn::make('location.name')->label('Location');
    }

    /** The signed quantity in the item's base unit; with $outward, the amount taken out shown as positive. */
    public static function quantity(bool $outward = false): TextColumn
    {
        return TextColumn::make('quantity')
            ->label('Quantity')
            ->state(function (StockMovement $record) use ($outward): string {
                $qty = $outward ? ltrim((string) $record->quantity, '-') : (string) $record->quantity;
                $sign = ! $outward && ! str_starts_with($qty, '-') ? '+' : '';

                return $sign.StockLedger::trim($qty).' '.$record->stockItem->baseUnit->code;
            })
            ->color(fn (StockMovement $record): string => $outward ? 'gray' : (str_starts_with((string) $record->quantity, '-') ? 'danger' : 'success'))
            ->weight(FontWeight::Medium)
            ->alignEnd();
    }

    /** The cost of the movement; with $outward, the cost of what was taken out shown as positive. */
    public static function value(bool $outward = false): TextColumn
    {
        return TextColumn::make('total_cost')
            ->label('Value')
            ->state(fn (StockMovement $record): string => StockDocumentForm::money($outward ? ltrim((string) $record->total_cost, '-') : (string) $record->total_cost))
            ->tooltip(fn (StockMovement $record): string => 'At '.StockDocumentForm::money((string) $record->unit_cost).' per '.$record->stockItem->baseUnit->code)
            ->alignEnd();
    }

    public static function by(): TextColumn
    {
        return TextColumn::make('createdBy.name')->label('By')->placeholder('POS');
    }
}
