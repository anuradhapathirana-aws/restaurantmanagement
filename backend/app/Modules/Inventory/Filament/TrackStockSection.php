<?php

namespace App\Modules\Inventory\Filament;

use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Enums\MenuItemKind;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin → Menu → Dishes, for a bought-in item while Inventory is on: **Track stock** and the stock
 * item it is sold from (LinkRetailStock, saved with the dish).
 */
final class TrackStockSection
{
    public static function make(): Section
    {
        return Section::make('Stock')
            ->description('Each sale takes one piece of the stock item, from the kitchen or bar\'s or the outlet\'s stock location.')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->columns(6)
            ->columnSpanFull()
            ->visible(fn (Get $get): bool => self::isRetail($get('kind')))
            ->schema([
                Toggle::make('track_stock')
                    ->label('Track stock')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Each sale takes this item out of stock, for bought-in items such as a bottle of beer.')
                    ->live()
                    ->inline(false),
                Select::make('stock_item_id')
                    ->label('Stock item')
                    ->options(fn (?string $state): array => StockItem::query()
                        ->where(fn (Builder $q): Builder => $q
                            ->where('is_active', true)->where('kind', StockItemKind::Retail)
                            ->whereHas('baseUnit', fn (Builder $u): Builder => $u->where('dimension', UnitDimension::Count))
                            ->orWhereKey($state))
                        ->orderBy('name')->get()
                        ->mapWithKeys(fn (StockItem $i): array => [$i->getKey() => "{$i->code} · {$i->name}"])->all())
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'A bought-in stock item kept in pieces.')
                    ->visible(fn (Get $get): bool => (bool) $get('track_stock'))
                    ->required()
                    ->columnSpan(3),
            ]);
    }

    private static function isRetail(mixed $kind): bool
    {
        return $kind === MenuItemKind::Retail || $kind === MenuItemKind::Retail->value;
    }
}
