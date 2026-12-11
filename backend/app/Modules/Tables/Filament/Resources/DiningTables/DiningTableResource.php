<?php

namespace App\Modules\Tables\Filament\Resources\DiningTables;

use App\Models\User;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Tables\Actions\SaveDiningTable;
use App\Modules\Tables\Enums\TableShape;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Filament\Resources\DiningTables\Pages\ManageDiningTables;
use App\Modules\Tables\Models\DiningTable;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Tables → Tables (spec §6): each table's code, section, seats and style. The style shows
 * wherever the cashier picks or opens a table. Nothing is deleted: a table is switched off.
 */
class DiningTableResource extends Resource
{
    protected static ?string $model = DiningTable::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Tables';

    protected static ?string $navigationLabel = 'Tables';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['section', 'outlet']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')
                    ->label('Table')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Its name on the floor plan, the tickets and the bill: T1, P5.')
                    ->required()
                    ->maxLength(10),
                Select::make('floor_section_id')
                    ->label('Section')
                    ->options(fn (?DiningTable $record): array => FloorSection::query()->with('outlet')
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->floor_section_id))
                        ->orderBy('sort')->get()
                        ->mapWithKeys(fn (FloorSection $s): array => [$s->getKey() => "{$s->name} ({$s->outlet->name})"])->all())
                    ->required()
                    ->columnSpan(2),
                TextInput::make('seats')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'How many guests the table seats.')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(SaveDiningTable::MAX_SEATS)
                    ->default(4)
                    ->required(),
                Select::make('shape')
                    ->label('Shape')
                    ->options(TableShape::class)
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'What the guests sit at. Shown on the floor plan and wherever a table is picked.')
                    ->default(TableShape::Rect->value)
                    ->required()
                    ->columnSpan(2),
                TextInput::make('sort')
                    ->label('Order')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Tables show in their section in this order.')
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
                TextColumn::make('code')
                    ->label('Table')
                    ->weight(FontWeight::Medium)
                    ->description(fn (DiningTable $record): string => $record->section->name ?? ''),
                TextColumn::make('seats')->numeric(),
                TextColumn::make('shape')->label('Shape')->badge()->color('gray'),
                TextColumn::make('status')->badge(),
                TextColumn::make('outlet.name')->label('Outlet'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('floor_section_id')->label('Section')->relationship('section', 'name'),
                SelectFilter::make('shape')->label('Shape')->options(TableShape::class),
                SelectFilter::make('status')->options(TableStatus::class),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (DiningTable $record, array $data): DiningTable => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?DiningTable $table, array $data): DiningTable
    {
        /** @var array{floor_section_id: string, code: string, seats: int|string, shape: string|TableShape, sort?: int|string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): DiningTable => app(SaveDiningTable::class)->handle($table, $data, $by), 'The table can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiningTables::route('/')];
    }
}
