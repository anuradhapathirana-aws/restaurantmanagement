<?php

namespace App\Modules\Billing\Filament\Resources\Reasons;

use App\Models\User;
use App\Modules\Billing\Actions\SaveReason;
use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Filament\Resources\Reasons\Pages\ManageReasons;
use App\Modules\Billing\Models\Reason;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Settings → Reasons (spec §9): the reason chips of the POS's discount and void dialogs,
 * in their order. Rows are switched off, never deleted.
 */
class ReasonResource extends Resource
{
    protected static ?string $model = Reason::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Void & discount reasons';

    protected static ?string $pluralModelLabel = 'void & discount reasons';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'label';

    /** Each dialog's chips together, in the order the POS shows them. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->orderBy('context')->orderBy('sort')->orderBy('label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                Select::make('context')
                    ->label('Used for')
                    ->options([
                        ReasonContext::Discount->value => ReasonContext::Discount->getLabel(),
                        ReasonContext::VoidLine->value => ReasonContext::VoidLine->getLabel(),
                        ReasonContext::VoidOrder->value => ReasonContext::VoidOrder->getLabel(),
                    ])
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'When the POS offers this reason: giving a discount, voiding an item or voiding an order.')
                    ->required()
                    ->columnSpan(2),
                TextInput::make('label')
                    ->label('Reason')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'As the chip shows it: Customer changed mind.')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                TextInput::make('sort')
                    ->label('Order')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Chips show in this order; the first is picked when the dialog opens.')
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
            ->columns([
                TextColumn::make('label')
                    ->label('Reason')
                    ->weight(FontWeight::Medium),
                TextColumn::make('context')
                    ->label('Used for')
                    ->badge()
                    ->icon(fn (ReasonContext $state): Heroicon => match ($state) {
                        ReasonContext::Discount => Heroicon::OutlinedReceiptPercent,
                        default => Heroicon::OutlinedNoSymbol,
                    })
                    ->color(fn (ReasonContext $state): string => $state === ReasonContext::Discount ? 'primary' : 'danger'),
                TextColumn::make('sort')->label('Order'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('context')->label('Used for')->options(ReasonContext::class),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (Reason $record, array $data): Reason => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Reason $reason, array $data): Reason
    {
        /** @var array{context: string, label: string, sort?: int|string|null, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): Reason => app(SaveReason::class)->handle($reason, $data, $by), 'The reason can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageReasons::route('/')];
    }
}
