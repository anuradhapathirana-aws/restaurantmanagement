<?php

namespace App\Modules\Tables\Filament\Resources\FloorSections;

use App\Core\Models\Outlet;
use App\Models\User;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Tables\Actions\SaveFloorSection;
use App\Modules\Tables\Filament\Resources\FloorSections\Pages\ManageFloorSections;
use App\Modules\Tables\Models\FloorSection;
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
 * Admin → Tables → Floor sections (spec §6): Indoor, Terrace, Bar counter, each a pane on the
 * POS floor plan, in this order. A short list, so no filters.
 */
class FloorSectionResource extends Resource
{
    protected static ?string $model = FloorSection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Tables';

    protected static ?string $navigationLabel = 'Floor sections';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('outlet')->withCount('tables');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'As the floor plan shows it: Indoor, Terrace.')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->options(fn (?FloorSection $record): array => Outlet::query()
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->outlet_id))
                        ->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?string => Outlet::query()->where('is_active', true)->orderBy('sort')->value('id'))
                    ->required()
                    ->columnSpan(2),
                TextInput::make('sort')
                    ->label('Order')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Sections show on the floor plan in this order.')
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
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (FloorSection $record): string => $record->outlet->name ?? ''),
                TextColumn::make('tables_count')
                    ->label('Tables')
                    ->badge()
                    ->icon(Heroicon::OutlinedTableCells)
                    ->color('primary'),
                TextColumn::make('sort')->label('Order'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (FloorSection $record, array $data): FloorSection => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?FloorSection $section, array $data): FloorSection
    {
        /** @var array{outlet_id: string, name: string, sort?: int|string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): FloorSection => app(SaveFloorSection::class)->handle($section, $data, $by), 'The section can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageFloorSections::route('/')];
    }
}
