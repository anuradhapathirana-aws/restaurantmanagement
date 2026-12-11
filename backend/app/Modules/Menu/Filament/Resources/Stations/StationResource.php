<?php

namespace App\Modules\Menu\Filament\Resources\Stations;

use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Models\User;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Menu\Actions\SaveStation;
use App\Modules\Menu\Filament\Resources\Stations\Pages\ManageStations;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\Station;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Menu → Kitchen & bar (stations in the code; F2 D8, F5): kitchen, bar, pastry… each with its ticket (KOT, BOT),
 * printer and display. Which station makes a dish is set per outlet in Dishes. A short list,
 * so no filters.
 */
class StationResource extends Resource
{
    protected static ?string $model = Station::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFire;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Kitchen & bar';

    protected static ?string $modelLabel = 'preparation area';

    protected static ?string $pluralModelLabel = 'kitchen & bar';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['outlet', 'printer']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Where the food or drinks are made, as the POS and the kitchen screen show it: Kitchen, Bar, Pastry.')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->options(fn (?Station $record): array => Outlet::query()
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->outlet_id))
                        ->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?string => Outlet::query()->where('is_active', true)->orderBy('sort')->value('id'))
                    ->required()
                    ->live()
                    ->columnSpan(2),
                TextInput::make('code')
                    ->label('Screen code')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'A short name used in the kitchen screen\'s address: /kds?station=kitchen.')
                    ->required()
                    ->maxLength(20),
                TextInput::make('ticket_prefix')
                    ->label('Ticket number prefix')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The letters before each ticket number: KOT makes KOT-0038 (kitchen order ticket), BOT is for the bar. It can\'t change once tickets are sent.')
                    ->required()
                    ->maxLength(6),
                TextInput::make('ticket_title')
                    ->label('Ticket title')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Printed at the top of the ticket, e.g. KITCHEN ORDER.')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('printer_id')
                    ->label('Printer')
                    ->options(fn (Get $get): array => Printer::query()
                        ->where('outlet_id', $get('outlet_id'))->where('is_active', true)
                        ->orderBy('name')->get()
                        ->mapWithKeys(fn (Printer $p): array => [$p->getKey() => "{$p->name} ({$p->address()})"])->all())
                    ->placeholder('No printer: the screen only')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The printer its tickets come out of. With no printer, tickets show only on the kitchen or bar screen.')
                    ->columnSpan(2),
                Select::make('stock_location_id')
                    ->label('Stock location')
                    ->options(fn (?Station $record): array => StockLocation::query()
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->stock_location_id))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder('The outlet\'s default')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Where stock is taken from for what this kitchen or bar makes. Empty: the outlet\'s default stock location.')
                    ->visible(fn (): bool => Modules::enabled('Inventory'))
                    ->columnSpan(2),
                TextInput::make('sort')
                    ->label('Order')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Lower numbers come first in lists.')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999)
                    ->default(0),
                Toggle::make('has_display')
                    ->label('Has a kitchen screen')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Tickets also show on a kitchen or bar screen, where staff mark them ready.')
                    ->default(true)
                    ->inline(false),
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
                    ->description(fn (Station $record): string => $record->code),
                TextColumn::make('ticket_prefix')
                    ->label('Tickets')
                    ->badge()
                    ->icon(Heroicon::OutlinedTicket)
                    ->color('primary')
                    ->description(fn (Station $record): string => $record->ticket_title),
                TextColumn::make('printer.name')
                    ->label('Printer')
                    ->description(fn (Station $record): string => $record->printer?->address() ?? '')
                    ->placeholder('Screen only'),
                TextColumn::make('outlet.name')->label('Outlet'),
                IconColumn::make('has_display')->label('Kitchen screen')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (Station $record, array $data): Station => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Station $station, array $data): Station
    {
        /** @var array{outlet_id: string, code: string, name: string, ticket_prefix: string, ticket_title: string, printer_id?: string|null, stock_location_id?: string|null, has_display?: bool, sort?: int|string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): Station => app(SaveStation::class)->handle($station, $data, $by), 'The station can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStations::route('/')];
    }
}
