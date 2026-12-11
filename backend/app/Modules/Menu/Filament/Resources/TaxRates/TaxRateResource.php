<?php

namespace App\Modules\Menu\Filament\Resources\TaxRates;

use App\Models\User;
use App\Modules\Menu\Actions\SaveTaxRate;
use App\Modules\Menu\Filament\Resources\TaxRates\Pages\ManageTaxRates;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\TaxRate;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Tax rates for menu items; the default one is used for new dishes. A short list, so no filters. */
class TaxRateResource extends Resource
{
    protected static ?string $model = TaxRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'As the bill shows it, e.g. VAT 18%.')
                    ->required()
                    ->maxLength(50)
                    ->columnSpan(2),
                TextInput::make('rate')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The percentage, e.g. 18 for 18%.')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->suffix('%')
                    ->regex('/^\d{1,3}(\.\d{1,2})?$/')
                    ->validationMessages(['regex' => 'Up to 2 decimals, e.g. 18 or 2.5.'])
                    ->required(),
                Toggle::make('is_default')
                    ->label('Default for new dishes')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'New dishes start with this tax rate. Only one rate can be the default.')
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
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight(FontWeight::Medium),
                TextColumn::make('rate')->suffix('%')->numeric(2),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (TaxRate $record, array $data): TaxRate => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?TaxRate $taxRate, array $data): TaxRate
    {
        /** @var array{name: string, rate: string, is_default?: bool, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): TaxRate => app(SaveTaxRate::class)->handle($taxRate, $data, $by), 'The tax rate can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxRates::route('/')];
    }
}
