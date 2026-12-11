<?php

namespace App\Modules\Inventory\Filament\Resources\Units;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveUnit;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Filament\Resources\Units\Pages\ManageUnits;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Menu\Filament\SaveThroughAction;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Admin → Inventory → Units (inventory-plan §3). g, ml and pcs are the base units stock is kept
 * in (only their name can change); others convert to one (kg = 1000 g, tot = 25 ml).
 * A short list, so no filters.
 */
class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Units';

    protected static ?int $navigationSort = 32;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $isBase = fn (?Unit $record): bool => (bool) $record?->is_base;

        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')
                    ->hintIcon($info, 'Short, as quantities show it: kg, tot.')
                    ->required()
                    ->maxLength(10)
                    ->disabled($isBase),
                TextInput::make('name')
                    ->required()
                    ->maxLength(30)
                    ->columnSpan(2),
                Select::make('dimension')
                    ->label('Unit type')
                    ->options(UnitDimension::class)
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'What the unit measures: weight (kg, g), volume (l, ml) or count (pcs, dozen).')
                    ->required()
                    ->live()
                    ->disabled($isBase),
                TextInput::make('factor_to_base')
                    ->label(fn (Get $get): string => 'Base units in one ('.match ($get('dimension') instanceof UnitDimension ? $get('dimension') : UnitDimension::tryFrom((string) $get('dimension'))) {
                        UnitDimension::Mass => 'g',
                        UnitDimension::Volume => 'ml',
                        UnitDimension::Count => 'pcs',
                        null => 'g, ml or pcs',
                    }.')')
                    ->hintIcon($info, 'How many g, ml or pcs make one of this unit: 1000 for kg, 25 for a tot.')
                    ->required()
                    ->numeric()
                    ->minValue(0.000001)
                    ->disabled($isBase),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('dimension')
            ->columns([
                TextColumn::make('code')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->description(fn (Unit $record): string => $record->name),
                TextColumn::make('dimension')
                    ->label('Unit type')
                    ->badge()
                    ->icon(fn (UnitDimension $state): Heroicon => match ($state) {
                        UnitDimension::Mass => Heroicon::OutlinedScale,
                        UnitDimension::Volume => Heroicon::OutlinedBeaker,
                        UnitDimension::Count => Heroicon::OutlinedHashtag,
                    })
                    ->color('primary'),
                TextColumn::make('factor_to_base')
                    ->label('In base units')
                    ->formatStateUsing(fn (Unit $record): string => rtrim(rtrim($record->factor_to_base, '0'), '.')),
                IconColumn::make('is_base')->label('Base unit')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (Unit $record, array $data): Unit => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Unit $unit, array $data): Unit
    {
        $data += ['code' => $unit?->code, 'dimension' => $unit?->dimension, 'factor_to_base' => $unit?->factor_to_base];

        /** @var array{code: string, name: string, dimension: string|UnitDimension, factor_to_base: string} $data */
        return SaveThroughAction::inModal(fn (User $by): Unit => app(SaveUnit::class)->handle($unit, $data, $by), 'The unit can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }
}
