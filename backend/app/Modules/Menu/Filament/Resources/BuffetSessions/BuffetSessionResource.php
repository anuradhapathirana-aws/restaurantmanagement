<?php

namespace App\Modules\Menu\Filament\Resources\BuffetSessions;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Models\User;
use App\Modules\Menu\Actions\SaveBuffetSession;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Filament\Resources\BuffetSessions\Pages\ManageBuffetSessions;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\BuffetSessionRate;
use App\Modules\Menu\Models\MenuItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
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
 * Admin → Menu → Buffet sessions (spec §4, F4 D3): hours and the adult and child cover dishes.
 * The prices are the cover dishes' prices, changed in Dishes (D2). A short list, so no filters.
 */
class BuffetSessionResource extends Resource
{
    protected static ?string $model = BuffetSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['outlet', 'rates.menuItem.prices']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'As the POS chip and the cart show it: Lunch, Dinner.')
                    ->required()
                    ->maxLength(30)
                    ->columnSpan(2),
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->options(fn (?BuffetSession $record): array => Outlet::query()
                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->outlet_id))
                        ->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?string => Outlet::query()->where('is_active', true)->orderBy('sort')->value('id'))
                    ->required()
                    ->columnSpan(2),
                TimePicker::make('starts_at')
                    ->label('Starts at')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The time the buffet opens. The POS offers this session between the start and end times.')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('ends_at')
                    ->label('Ends at')
                    ->seconds(false)
                    ->required(),
                TextInput::make('sort')
                    ->label('Order')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999)
                    ->default(0)
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The order of the session chips on the POS.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false),
                Select::make('adult_item_id')
                    ->label('Adult cover dish')
                    ->options(fn (): array => self::coverOptions())
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Prices come from the cover dishes. Change them in Dishes.')
                    ->required()
                    ->columnSpan(2),
                Select::make('child_item_id')
                    ->label('Child cover dish')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The dish charged once for each child. Its price is set in Dishes.')
                    ->options(fn (): array => self::coverOptions())
                    ->required()
                    ->columnSpan(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (BuffetSession $record): string => $record->hours()),
                TextColumn::make('outlet.name')->label('Outlet'),
                TextColumn::make('adult')
                    ->label('Adult')
                    ->state(fn (BuffetSession $record): string => self::coverLabel($record, GuestKind::Adult))
                    ->description(fn (BuffetSession $record): string => self::coverPrice($record, GuestKind::Adult)),
                TextColumn::make('child')
                    ->label('Child')
                    ->state(fn (BuffetSession $record): string => self::coverLabel($record, GuestKind::Child))
                    ->description(fn (BuffetSession $record): string => self::coverPrice($record, GuestKind::Child)),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->fillForm(fn (BuffetSession $record): array => self::formData($record))
                    ->using(fn (BuffetSession $record, array $data): BuffetSession => self::save($record, $data)),
            ]);
    }

    /** @return array<string, mixed> */
    public static function formData(BuffetSession $record): array
    {
        return [
            ...$record->only(['name', 'outlet_id', 'sort', 'is_active']),
            'starts_at' => substr($record->starts_at, 0, 5),
            'ends_at' => substr($record->ends_at, 0, 5),
            'adult_item_id' => $record->coverItemId(GuestKind::Adult),
            'child_item_id' => $record->coverItemId(GuestKind::Child),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function save(?BuffetSession $session, array $data): BuffetSession
    {
        /** @var array{outlet_id: string, name: string, starts_at: string, ends_at: string, sort?: int|string|null, is_active?: bool, adult_item_id: string, child_item_id: string} $data */
        return SaveThroughAction::inModal(fn (User $by): BuffetSession => app(SaveBuffetSession::class)->handle($session, $data, $by), 'The buffet session can\'t be saved.');
    }

    /** "801 Lunch buffet, adult (LKR 3,500.00)", at the Buffet price, for every active buffet-cover dish. @return array<string, string> */
    private static function coverOptions(): array
    {
        $currency = SaveThroughAction::currency();

        return MenuItem::query()->where('kind', MenuItemKind::BuffetCover)->where('is_active', true)->with('prices')->orderBy('code')->get()
            ->mapWithKeys(fn (MenuItem $item): array => [$item->getKey() => "{$item->code} {$item->name} ({$currency} ".number_format((float) $item->priceFor(null, OrderType::Buffet), 2).')'])
            ->all();
    }

    private static function cover(BuffetSession $record, GuestKind $kind): ?MenuItem
    {
        return $record->rates->first(fn (BuffetSessionRate $rate): bool => $rate->guest_kind === $kind)?->menuItem;
    }

    private static function coverLabel(BuffetSession $record, GuestKind $kind): string
    {
        $item = self::cover($record, $kind);

        return $item === null ? '–' : "{$item->code} {$item->name}";
    }

    private static function coverPrice(BuffetSession $record, GuestKind $kind): string
    {
        $item = self::cover($record, $kind);

        // The price the POS charges at this outlet (Buffet and outlet overrides first).
        return $item === null ? '' : SaveThroughAction::currency().' '.number_format((float) $item->priceFor($record->outlet_id, OrderType::Buffet), 2);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBuffetSessions::route('/')];
    }
}
