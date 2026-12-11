<?php

namespace App\Modules\Billing\Filament\Resources\Reasons;

use App\Core\Licensing\Modules;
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

    /** Inventory (F15): what a void with the reason does to the stock of a sent line. */
    private const STOCK_ACTIONS = ['return' => 'Back to stock', 'waste' => 'Written off'];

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
                Select::make('stock_action')
                    ->label('Stock of a sent item')
                    ->options(self::STOCK_ACTIONS)
                    ->placeholder('Written off')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Back to stock: nothing was made (wrong item, out of stock). Written off: it was already made. Bought-in items always go back to stock.')
                    ->visible(fn (Get $get): bool => Modules::enabled('Inventory') && in_array(self::contextValue($get('context')), [ReasonContext::VoidLine->value, ReasonContext::VoidOrder->value], true))
                    ->columnSpan(2),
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
                TextColumn::make('stock_action')
                    ->label('Stock')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::STOCK_ACTIONS[$state] ?? '')
                    ->color(fn (?string $state): string => $state === 'return' ? 'success' : 'danger')
                    ->icon(fn (?string $state): Heroicon => $state === 'return' ? Heroicon::OutlinedArrowUturnLeft : Heroicon::OutlinedTrash)
                    ->visible(fn (): bool => Modules::enabled('Inventory')),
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

    private static function contextValue(mixed $context): ?string
    {
        return $context instanceof ReasonContext ? $context->value : (is_string($context) ? $context : null);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Reason $reason, array $data): Reason
    {
        /** @var array{context: string, label: string, sort?: int|string|null, is_active?: bool, stock_action?: string|null} $data */
        return SaveThroughAction::inModal(fn (User $by): Reason => app(SaveReason::class)->handle($reason, $data, $by), 'The reason can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageReasons::route('/')];
    }
}
