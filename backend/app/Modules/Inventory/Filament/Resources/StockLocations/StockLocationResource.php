<?php

namespace App\Modules\Inventory\Filament\Resources\StockLocations;

use App\Core\Models\Outlet;
use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockLocation;
use App\Modules\Inventory\Enums\StockLocationKind;
use App\Modules\Inventory\Filament\Resources\StockLocations\Pages\ManageStockLocations;
use App\Modules\Inventory\Models\StockLocation;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Inventory → Stock locations: where stock sits (MAIN-STORE, KITCHEN, BAR, POOL-BAR,
 * MINIBAR). A short list, so no filters. Switched off only when empty.
 */
class StockLocationResource extends Resource
{
    protected static ?string $model = StockLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock locations';

    protected static ?string $modelLabel = 'stock location';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;

        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')
                    ->hintIcon($info, 'Short, in capitals: MAIN-STORE, BAR.')
                    ->required()
                    ->maxLength(20)
                    ->regex('/^[A-Za-z0-9-]+$/')
                    ->validationMessages(['regex' => 'Use letters, digits and dashes only.']),
                TextInput::make('name')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('kind')
                    ->label('Location type')
                    ->hintIcon($info, 'A store room, a kitchen, a bar, an outlet\'s own store or a minibar.')
                    ->options(StockLocationKind::class)
                    ->required(),
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->placeholder('Central (no outlet)')
                    ->hintIcon($info, 'The outlet this store belongs to. The main store is central.')
                    ->options(fn (?StockLocation $record): array => Outlet::query()
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->outlet_id))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->columnSpan(2),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('outlet'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockLocation $record): string => $record->code),
                TextColumn::make('kind')
                    ->badge()
                    ->icon(fn (StockLocationKind $state): Heroicon => match ($state) {
                        StockLocationKind::Store => Heroicon::OutlinedArchiveBox,
                        StockLocationKind::Kitchen => Heroicon::OutlinedFire,
                        StockLocationKind::Bar => Heroicon::OutlinedBeaker,
                        StockLocationKind::Outlet => Heroicon::OutlinedBuildingStorefront,
                        StockLocationKind::Minibar => Heroicon::OutlinedKey,
                    })
                    ->color(fn (StockLocationKind $state): string => $state === StockLocationKind::Store ? 'primary' : 'gray'),
                TextColumn::make('outlet.name')
                    ->label('Outlet')
                    ->placeholder('Central'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (StockLocation $record, array $data): StockLocation => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?StockLocation $location, array $data): StockLocation
    {
        /** @var array{code: string, name: string, kind: string, outlet_id?: string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): StockLocation => app(SaveStockLocation::class)->handle($location, $data, $by), 'The location can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockLocations::route('/')];
    }
}
