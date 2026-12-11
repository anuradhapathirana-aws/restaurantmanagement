<?php

namespace App\Core\Filament\Resources\Printers;

use App\Core\Enums\PrinterConnection;
use App\Core\Enums\PrinterPurpose;
use App\Core\Filament\Resources\Printers\Pages\ManagePrinters;
use App\Core\Models\Printer;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kitchen, bar and counter printers. Network printers take ESC/POS on TCP 9100;
 * a Windows printer (the POS Lite USB counter printer) is named by its Windows name.
 * Stations and which printer each one uses come with F5.
 */
class PrinterResource extends Resource
{
    protected static ?string $model = Printer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 4;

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
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->relationship('outlet', 'name')
                    ->required()
                    ->columnSpan(2),
                Select::make('purpose')
                    ->label('Used for')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'What this printer prints: kitchen and bar tickets, bills and receipts, or reports.')
                    ->options(PrinterPurpose::class)
                    ->required()
                    ->columnSpan(2),
                Select::make('connection')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Network: the printer is plugged into the hotel network. Windows: it is plugged into this server by USB.')
                    ->options(PrinterConnection::class)
                    ->default(PrinterConnection::Network)
                    ->required()
                    ->live()
                    ->columnSpan(2),
                TextInput::make('host')
                    ->label(fn (Get $get): string => self::isWindows($get) ? 'Windows printer name' : 'IP address')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, fn (Get $get): string => self::isWindows($get)
                        ? 'The name the printer has in Windows Settings → Printers.'
                        : 'The printer\'s fixed IP address on the hotel network.')
                    ->required()
                    ->maxLength(100)
                    ->rules(fn (Get $get): array => self::isWindows($get) ? [] : ['ip'])
                    ->columnSpan(fn (Get $get): int => self::isWindows($get) ? 4 : 3),
                TextInput::make('port')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Almost always 9100. Change it only if the printer\'s manual says so.')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(65535)
                    ->default(9100)
                    ->required(fn (Get $get): bool => ! self::isWindows($get))
                    ->hidden(fn (Get $get): bool => self::isWindows($get))
                    ->dehydrateStateUsing(fn (Get $get, mixed $state): mixed => self::isWindows($get) ? null : $state)
                    ->columnSpan(1),
                Select::make('paper_mm')
                    ->label('Paper width')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The width of the paper roll. Most receipt printers take 80 mm.')
                    ->options([80 => '80 mm', 58 => '58 mm'])
                    ->default(80)
                    ->required()
                    ->columnSpan(2),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false)
                    ->columnSpan(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('outlet'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->sortable(),
                TextColumn::make('purpose')
                    ->label('Used for')
                    ->badge()
                    ->icon(fn (PrinterPurpose $state): Heroicon => match ($state) {
                        PrinterPurpose::Ticket => Heroicon::OutlinedFire,
                        PrinterPurpose::Receipt => Heroicon::OutlinedReceiptPercent,
                        PrinterPurpose::Report => Heroicon::OutlinedDocumentChartBar,
                    })
                    ->color(fn (PrinterPurpose $state): string => match ($state) {
                        PrinterPurpose::Ticket => 'warning',
                        PrinterPurpose::Receipt => 'primary',
                        PrinterPurpose::Report => 'gray',
                    }),
                TextColumn::make('address')
                    ->label('Address')
                    ->state(fn (Printer $record): string => $record->address())
                    ->description(fn (Printer $record): string => $record->connection->getLabel())
                    ->fontFamily('mono')
                    ->copyable(),
                TextColumn::make('outlet.name')
                    ->label('Outlet'),
                TextColumn::make('paper_mm')
                    ->label('Paper')
                    ->suffix(' mm'),
                TextColumn::make('last_error_at')
                    ->label('Last error')
                    ->since()
                    ->color('danger')
                    ->placeholder('None'),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name'),
                SelectFilter::make('purpose')->label('Used for')->options(PrinterPurpose::class),
                SelectFilter::make('connection')->options(PrinterConnection::class),
                SelectFilter::make('paper_mm')->label('Paper width')->options([80 => '80 mm', 58 => '58 mm']),
                TernaryFilter::make('last_error_at')
                    ->label('Printing errors')
                    ->nullable()
                    ->trueLabel('Has errors')
                    ->falseLabel('No errors'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePrinters::route('/'),
        ];
    }

    private static function isWindows(Get $get): bool
    {
        $connection = $get('connection');

        return $connection === PrinterConnection::Windows || $connection === PrinterConnection::Windows->value;
    }
}
