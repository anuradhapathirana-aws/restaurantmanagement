<?php

namespace App\Modules\Inventory\Filament\Resources\StockCategories;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockCategory;
use App\Modules\Inventory\Filament\Resources\StockCategories\Pages\ManageStockCategories;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Menu\Filament\SaveThroughAction;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Inventory → Stock categories: groups for reports and counts (Vegetables, Spirits,
 * Amenities), one level of sub-categories at most. Switched off, never deleted.
 */
class StockCategoryResource extends Resource
{
    protected static ?string $model = StockCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock categories';

    protected static ?string $modelLabel = 'stock category';

    protected static ?int $navigationSort = 31;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('parent_id')
                    ->label('Parent category')
                    ->placeholder('Top level')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Optional: put it inside a top-level category, e.g. Spirits inside Beverages.')
                    ->options(fn (?StockCategory $record): array => StockCategory::query()->whereNull('parent_id')
                        ->where('is_active', true)->whereKeyNot($record?->getKey())->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->columnSpan(2),
                TextInput::make('sort')
                    ->label('Order')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999)
                    ->default(0),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('parent'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockCategory $record): ?string => $record->parent ? "Inside {$record->parent->name}" : null),
                TextColumn::make('sort')->label('Order'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('parent_id')
                    ->label('Parent category')
                    ->options(fn (): array => StockCategory::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all()),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (StockCategory $record, array $data): StockCategory => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?StockCategory $category, array $data): StockCategory
    {
        /** @var array{name: string, parent_id?: string|null, sort?: int|string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): StockCategory => app(SaveStockCategory::class)->handle($category, $data, $by), 'The category can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockCategories::route('/')];
    }
}
