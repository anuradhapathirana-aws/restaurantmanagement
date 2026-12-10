<?php

namespace App\Modules\Inventory\Filament;

use App\Models\User;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemUnit;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Filament\SaveThroughAction;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fields and filters shared by the stock document screens (goods received, adjustments,
 * transfers): the item and pack pickers on each line, quantities shown with their pack, and the
 * house filters (location, who, date range).
 */
final class StockDocumentForm
{
    /** The line's stock item; picking one sets the pack to the one it is usually bought (or counted) in. */
    public static function itemSelect(string $defaultPack = 'is_purchase_default'): Select
    {
        return Select::make('stock_item_id')
            ->hiddenLabel()
            ->placeholder('Choose an item')
            ->options(fn (): array => StockItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (StockItem $item): array => [$item->getKey() => "{$item->name} ({$item->code})"])->all())
            ->required()
            ->afterStateUpdated(fn (?string $state, Set $set) => $set('stock_item_unit_id', $state === null ? null
                : StockItemUnit::query()->where('stock_item_id', $state)->where($defaultPack, true)->value('id')));
    }

    /** The pack the quantity is in; left empty, the quantity is in the item's base unit. */
    public static function packSelect(): Select
    {
        return Select::make('stock_item_unit_id')
            ->hiddenLabel()
            ->placeholder(fn (Get $get): string => self::baseUnit($get('stock_item_id')) ?? 'Base unit')
            ->options(fn (Get $get): array => blank($get('stock_item_id')) ? [] : StockItemUnit::query()
                ->where('stock_item_id', $get('stock_item_id'))->orderBy('factor_to_base')->get()
                ->mapWithKeys(fn (StockItemUnit $pack): array => [$pack->getKey() => "{$pack->label} (".StockLedger::trim($pack->factor_to_base).')'])->all());
    }

    /** "2 × Case 24 (48 pcs)", or "12 pcs" for a line in the base unit. */
    public static function quantity(?string $qty, ?StockItemUnit $pack, StockItem $item): string
    {
        if ($qty === null) {
            return '–';
        }
        $unit = $item->baseUnit->code;
        if ($pack === null) {
            return StockLedger::trim($qty).' '.$unit;
        }

        return StockLedger::trim($qty).' × '.$pack->label.' ('.StockLedger::trim(BigDecimal::of($qty)->multipliedBy($pack->factor_to_base)).' '.$unit.')';
    }

    /** "LKR 2,880.00" */
    public static function money(BigDecimal|string|null $amount): string
    {
        return SaveThroughAction::currency().' '.number_format((float) (string) ($amount ?? '0'), 2);
    }

    /** qty × price for a line still being typed, shown while editing (the server works out the real total). */
    public static function lineTotal(mixed $qty, mixed $price): string
    {
        try {
            return self::money(BigDecimal::of(trim((string) $qty) ?: '0')->multipliedBy(trim((string) $price) ?: '0')->toScale(2, RoundingMode::HalfUp));
        } catch (MathException) {
            return '–';
        }
    }

    /** @return array<string, string> active stock locations, plus the one a record already names */
    public static function locations(?string $keep = null): array
    {
        return StockLocation::query()->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($keep))
            ->orderBy('code')->pluck('name', 'id')->all();
    }

    public static function locationFilter(string $column, string $label): SelectFilter
    {
        return SelectFilter::make($column)
            ->label($label)
            ->options(fn (): array => StockLocation::query()->orderBy('code')->pluck('name', 'id')->all());
    }

    /** Who made, posted or sent a document: only the people who appear in that column. */
    public static function userFilter(string $table, string $column, string $label): SelectFilter
    {
        return SelectFilter::make($column)
            ->label($label)
            ->options(fn (): array => User::query()->whereIn('id', fn ($q) => $q->select($column)->from($table))
                ->orderBy('name')->pluck('name', 'id')->all())
            ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where($column, $data['value']) : $query);
    }

    public static function dateFilter(string $column, string $label): Filter
    {
        return Filter::make($column)
            ->label($label)
            ->schema([
                DatePicker::make('from')->label("{$label} on or after")->native(false),
                DatePicker::make('until')->label("{$label} on or before")->native(false),
            ])
            ->columns(2)
            ->columnSpan(2)
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '<=', $date)))
            ->indicateUsing(fn (array $data): array => array_values(array_filter([
                filled($data['from'] ?? null) ? "{$label} from ".Carbon::parse($data['from'])->format('j M Y') : null,
                filled($data['until'] ?? null) ? "{$label} until ".Carbon::parse($data['until'])->format('j M Y') : null,
            ])));
    }

    /** The trimmed value of a form row's field, or null. */
    public static function blank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @param  Model  $line  a document line (stockItem and pack are loaded if they aren't yet) */
    public static function lineQuantity(Model $line, string $column): string
    {
        $line->loadMissing(['stockItem.baseUnit', 'pack']);
        /** @var StockItem $item */
        $item = $line->getRelation('stockItem');
        /** @var StockItemUnit|null $pack */
        $pack = $line->getRelation('pack');
        $qty = $line->getAttribute($column);

        return self::quantity($qty === null ? null : (string) $qty, $pack, $item);
    }

    private static function baseUnit(?string $stockItemId): ?string
    {
        return $stockItemId === null ? null : StockItem::query()->with('baseUnit')->find($stockItemId)?->baseUnit->code;
    }
}
