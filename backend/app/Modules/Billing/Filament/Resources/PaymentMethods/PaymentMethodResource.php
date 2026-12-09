<?php

namespace App\Modules\Billing\Filament\Resources\PaymentMethods;

use App\Models\User;
use App\Modules\Billing\Actions\SavePaymentMethod;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Filament\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Menu\Filament\SaveThroughAction;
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
 * Admin → Settings → Payment methods (spec §10): the method chips of the POS payment dialog, in
 * their order. Rows are switched off, never deleted.
 */
class PaymentMethodResource extends Resource
{
    protected static ?string $model = PaymentMethod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Payment methods';

    protected static ?int $navigationSort = 45;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->orderBy('sort')->orderBy('name');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->label('Name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'As the chip and the receipt show it: Visa.')
                    ->required()
                    ->maxLength(40)
                    ->columnSpan(2),
                TextInput::make('code')
                    ->label('Code')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'A short code for reports, e.g. visa. It can\'t change once the method is added.')
                    ->required()
                    ->maxLength(20)
                    ->regex('/^[a-z0-9_]+$/')
                    ->validationMessages(['regex' => 'Use small letters, digits and _ only.'])
                    ->disabled(fn (?PaymentMethod $record): bool => $record !== null),
                TextInput::make('sort')
                    ->label('Order')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Chips show in this order.')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999)
                    ->default(0),
                Select::make('kind')
                    ->label('Kind')
                    ->options(collect(PaymentMethodKind::cases())->reject(fn (PaymentMethodKind $k): bool => $k === PaymentMethodKind::RoomCharge)
                        ->mapWithKeys(fn (PaymentMethodKind $k): array => [$k->value => $k->getLabel()])->all())
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Cash gives change and opens the drawer. Bank transfer, cheque and voucher ask for a reference.')
                    ->required()
                    ->live()
                    ->disabled(fn (?PaymentMethod $record): bool => $record?->kind === PaymentMethodKind::RoomCharge)
                    ->columnSpan(2),
                TextInput::make('reference_label')
                    ->label('Reference field')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The field\'s label on the POS, e.g. Transfer reference.')
                    ->maxLength(40)
                    ->visible(fn (Get $get): bool => in_array($get('kind'), ['bank', 'cheque', 'voucher'], true))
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
            ->columns([
                TextColumn::make('name')
                    ->label('Method')
                    ->weight(FontWeight::Medium)
                    ->description(fn (PaymentMethod $record): string => $record->code),
                TextColumn::make('kind')
                    ->label('Kind')
                    ->badge()
                    ->icon(fn (PaymentMethodKind $state): Heroicon => match ($state) {
                        PaymentMethodKind::Cash => Heroicon::OutlinedBanknotes,
                        PaymentMethodKind::Card => Heroicon::OutlinedCreditCard,
                        PaymentMethodKind::RoomCharge => Heroicon::OutlinedKey,
                        default => Heroicon::OutlinedBuildingLibrary,
                    })
                    ->color(fn (PaymentMethodKind $state): string => match ($state) {
                        PaymentMethodKind::Cash => 'success',
                        PaymentMethodKind::Card => 'primary',
                        PaymentMethodKind::RoomCharge => 'info',
                        default => 'warning',
                    }),
                TextColumn::make('reference_label')->label('Reference field')->placeholder('–'),
                TextColumn::make('sort')->label('Order'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Kind')->options(PaymentMethodKind::class),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (PaymentMethod $record, array $data): PaymentMethod => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?PaymentMethod $method, array $data): PaymentMethod
    {
        /** @var array{code?: string|null, name: string, kind?: string|null, reference_label?: string|null, sort?: int|string|null, is_active?: bool} $data */
        $data['kind'] ??= $method?->kind->value ?? 'cash';

        return SaveThroughAction::inModal(fn (User $by): PaymentMethod => app(SavePaymentMethod::class)->handle($method, $data, $by), 'The payment method can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePaymentMethods::route('/')];
    }
}
