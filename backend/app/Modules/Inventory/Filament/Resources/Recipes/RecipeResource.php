<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes;

use App\Modules\Inventory\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use UnitEnum;

/**
 * Admin → Inventory → Recipes (inventory-plan §4, §9.1): what one portion of a dish or an option
 * uses, and what one batch of a prep item takes, with its cost today, the price, the food cost %
 * (red above the target) and the margin. Saving makes a new version (SaveRecipe); **Stop taking
 * stock** switches it off (StopRecipe). The list shows each owner's latest version.
 */
class RecipeResource extends Resource
{
    protected static ?string $model = Recipe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Recipes';

    protected static ?string $modelLabel = 'recipe';

    protected static ?int $navigationSort = 11;

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $isPrep = fn (Get $get): bool => $get('owner_type') === RecipeOwners::PREP;

        return $schema
            ->components([
                Section::make('Recipe')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        Select::make('owner_type')
                            ->label('Recipe for')
                            ->options(RecipeOwners::kinds())
                            ->default(fn (): string => (string) (request()->query('owner_type') ?: RecipeOwners::DISH))
                            ->afterStateUpdated(fn (Set $set) => $set('owner_id', null))
                            ->disabledOn('edit')
                            ->required()
                            ->columnSpan(2),
                        Select::make('owner_id')
                            ->label(fn (Get $get): string => match ($get('owner_type')) {
                                RecipeOwners::OPTION => 'Option',
                                RecipeOwners::PREP => 'Stock item',
                                default => 'Dish',
                            })
                            ->options(fn (Get $get): array => RecipeOwners::options($get('owner_type'), $get('owner_id')))
                            ->default(fn (): ?string => request()->query('owner_id'))
                            ->hintIcon($info, 'Only those without a recipe are listed. A dish leaves out what a required option replaces (the protein); each option carries its own ingredients.')
                            ->disabledOn('edit')
                            ->required()
                            ->columnSpan(2),
                        TextInput::make('yield_qty')
                            ->label('One batch makes')
                            ->numeric()
                            ->minValue(0.001)
                            ->visible($isPrep)
                            ->required($isPrep)
                            ->columnSpan(1),
                        Select::make('yield_unit_id')
                            ->label('Unit')
                            ->options(fn (Get $get): array => RecipeForm::unitsFor(RecipeOwners::find(RecipeOwners::PREP, $get('owner_id'))))
                            ->visible($isPrep)
                            ->required($isPrep)
                            ->columnSpan(1),
                        TextInput::make('note')
                            ->label('Method or note')
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make('Ingredients')
                    ->icon(Heroicon::OutlinedCube)
                    ->description(fn (Get $get): string => $isPrep($get) ? 'What one batch takes.' : 'What one portion uses.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->addActionLabel('Add an ingredient')
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Stock item'),
                                TableColumn::make('Qty')->width('8rem'),
                                TableColumn::make('Unit')->width('9rem'),
                                TableColumn::make('Waste %')->width('7rem'),
                                TableColumn::make('Cost')->alignment(Alignment::End)->width('9rem'),
                            ])
                            ->schema([
                                Select::make('stock_item_id')
                                    ->hiddenLabel()
                                    ->placeholder('Choose an item')
                                    ->options(fn (Get $get): array => RecipeForm::stockItems($get('stock_item_id')))
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('unit_id', $state === null ? null : StockItem::query()->whereKey($state)->value('base_unit_id')))
                                    ->required(),
                                TextInput::make('quantity')->hiddenLabel()->required()->numeric()->minValue(0.001),
                                Select::make('unit_id')
                                    ->hiddenLabel()
                                    ->options(fn (Get $get): array => RecipeForm::unitsFor(blank($get('stock_item_id')) ? null : StockItem::query()->with('baseUnit')->find($get('stock_item_id'))))
                                    ->required(),
                                TextInput::make('waste_percent')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(99.99)
                                    ->placeholder('0'),
                                Text::make(fn (Get $get): string => RecipeForm::lineCost($get('stock_item_id'), $get('unit_id'), $get('quantity'), $get('waste_percent')))
                                    ->weight(FontWeight::Medium),
                            ]),
                        Text::make(fn (Get $get): string => RecipeForm::summary($get('owner_type'), $get('owner_id'), (array) $get('lines'), $get('yield_qty'), $get('yield_unit_id')))
                            ->weight(FontWeight::Bold)
                            ->color(fn (Get $get): string => RecipeForm::isAboveTarget($get('owner_type'), $get('owner_id'), (array) $get('lines')) ? 'danger' : 'gray'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, $livewire): Builder => self::listQuery($query, (bool) ($livewire->tableFilters['earlier_versions']['isActive'] ?? false)))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('owner')
                    ->label('Recipe for')
                    ->state(fn (Recipe $record): string => RecipeOwners::name($record->recipeable))
                    ->description(fn (Recipe $record): string => RecipeOwners::detail($record->recipeable))
                    ->weight(FontWeight::Medium),
                TextColumn::make('recipeable_type')
                    ->label('Kind')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => RecipeOwners::kindLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        RecipeOwners::DISH => 'primary',
                        RecipeOwners::OPTION => 'info',
                        default => 'warning',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        RecipeOwners::DISH => Heroicon::OutlinedCake,
                        RecipeOwners::OPTION => Heroicon::OutlinedAdjustmentsHorizontal,
                        default => Heroicon::OutlinedBeaker,
                    }),
                TextColumn::make('lines_count')
                    ->label('Ingredients')
                    ->state(fn (Recipe $record): int => $record->lines->count())
                    ->alignment(Alignment::End),
                TextColumn::make('cost')
                    ->label('Cost')
                    ->state(fn (Recipe $record): string => RecipeForm::recordCost($record))
                    ->description(fn (Recipe $record): string => RecipeForm::recordCostBasis($record))
                    ->alignment(Alignment::End),
                TextColumn::make('price')
                    ->state(fn (Recipe $record): string => RecipeForm::recordPrice($record))
                    ->alignment(Alignment::End),
                TextColumn::make('food_cost')
                    ->label('Food cost')
                    ->state(fn (Recipe $record): string => RecipeForm::recordFoodCost($record) ?? '–')
                    ->badge()
                    ->color(fn (Recipe $record): string => RecipeForm::recordFoodCost($record) === null ? 'gray' : (RecipeForm::recordAboveTarget($record) ? 'danger' : 'success'))
                    ->icon(fn (Recipe $record): ?Heroicon => RecipeForm::recordAboveTarget($record) ? Heroicon::OutlinedExclamationTriangle : null),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Taking stock' : 'Stopped')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedPauseCircle)
                    ->description(fn (Recipe $record): string => "Version {$record->version}"),
                TextColumn::make('updated_at')
                    ->label('Saved')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (Recipe $record): string => $record->updater->name ?? '')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('recipeable_type')->label('Kind')->options(RecipeOwners::kinds()),
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->trueLabel('Taking stock')
                    ->falseLabel('Stopped')
                    ->placeholder('All'),
                StockDocumentForm::userFilter('recipes', 'updated_by', 'Saved by'),
                StockDocumentForm::dateFilter('updated_at', 'Saved'),
                Filter::make('earlier_versions')->label('Show earlier versions')->toggle()->query(fn (Builder $query): Builder => $query),
            ])
            ->recordActions([
                EditAction::make()->label(fn (Recipe $record): string => $record->is_active ? 'Edit' : 'Open'),
            ]);
    }

    /**
     * Each owner's latest version (or every version), without the bought-in items: those take
     * stock through their Track stock switch, not a recipe.
     *
     * @param  Builder<Recipe>  $query
     * @return Builder<Recipe>
     */
    private static function listQuery(Builder $query, bool $everyVersion): Builder
    {
        return $query
            ->with([
                'recipeable' => fn (MorphTo $morph): MorphTo => $morph->morphWith([Modifier::class => ['group'], MenuItem::class => ['taxRate'], StockItem::class => ['baseUnit']]),
                'lines.stockItem', 'lines.unit', 'yieldUnit', 'updater',
            ])
            ->whereNot(fn (Builder $q): Builder => $q->where('recipeable_type', RecipeOwners::DISH)
                ->whereIn('recipeable_id', MenuItem::withTrashed()->select('id')->where('kind', MenuItemKind::Retail)))
            ->when(! $everyVersion, fn (Builder $q): Builder => $q
                ->whereRaw('recipes.version = (select max(r2.version) from recipes r2 where r2.recipeable_type = recipes.recipeable_type and r2.recipeable_id = recipes.recipeable_id)'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecipes::route('/'),
            'create' => CreateRecipe::route('/create'),
            'edit' => EditRecipe::route('/{record}/edit'),
        ];
    }
}
