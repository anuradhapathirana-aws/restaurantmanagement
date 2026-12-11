<?php

namespace App\Modules\Inventory\Filament\Resources\Suppliers;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveSupplier;
use App\Modules\Inventory\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Menu\Filament\SaveThroughAction;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Admin → Inventory → Suppliers (F14 basic: who they are and how to reach them; F16 adds the
 * items and prices they sell). Switched off, never deleted.
 */
class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Suppliers';

    protected static ?int $navigationSort = 34;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;

        return $schema
            ->columns(6)
            ->components([
                TextInput::make('code')
                    ->hintIcon($info, 'Short, in capitals: KEELLS.')
                    ->required()
                    ->maxLength(20),
                TextInput::make('name')
                    ->required()
                    ->maxLength(120)
                    ->columnSpan(3),
                TextInput::make('tax_reg_no')
                    ->label('VAT reg. no.')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The supplier\'s VAT registration number, from their tax invoice.')
                    ->maxLength(30)
                    ->columnSpan(2),
                TextInput::make('contact_name')
                    ->label('Contact person')
                    ->maxLength(80)
                    ->columnSpan(2),
                TextInput::make('phone')
                    ->tel()
                    ->maxLength(30)
                    ->columnSpan(2),
                TextInput::make('email')
                    ->email()
                    ->maxLength(120)
                    ->columnSpan(2),
                Textarea::make('address')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull(),
                TextInput::make('payment_terms_days')
                    ->label('Pay within (days)')
                    ->hintIcon($info, '0 = cash on delivery.')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(365)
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
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (Supplier $record): string => $record->code),
                TextColumn::make('contact_name')->label('Contact')->placeholder('–'),
                TextColumn::make('phone')->copyable()->placeholder('–'),
                TextColumn::make('email')->copyable()->placeholder('–'),
                TextColumn::make('payment_terms_days')
                    ->label('Pay within')
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'On delivery' : "{$state} days"),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('3xl')
                    ->using(fn (Supplier $record, array $data): Supplier => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Supplier $supplier, array $data): Supplier
    {
        /** @var array{code: string, name: string, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): Supplier => app(SaveSupplier::class)->handle($supplier, $data, $by), 'The supplier can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
