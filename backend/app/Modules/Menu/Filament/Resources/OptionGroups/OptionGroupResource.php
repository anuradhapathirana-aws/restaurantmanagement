<?php

namespace App\Modules\Menu\Filament\Resources\OptionGroups;

use App\Core\Licensing\Modules;
use App\Models\User;
use App\Modules\Inventory\Filament\RecipeLinks;
use App\Modules\Menu\Actions\SaveModifierGroup;
use App\Modules\Menu\Enums\ModifierSelection;
use App\Modules\Menu\Filament\Resources\OptionGroups\Pages\ManageOptionGroups;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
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
 * Option sets shown in the POS options dialog (spec §2.5): Protein, Spice level, Extras…
 * A group is shared by every dish it is linked to (on the dish). An option taken out of the
 * list is switched off, never deleted.
 */
class OptionGroupResource extends Resource
{
    protected static ?string $model = ModifierGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'choice group';

    protected static ?string $pluralModelLabel = 'add-ons & choices';

    protected static ?string $navigationLabel = 'Add-ons & choices';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $multi = fn (Get $get): bool => in_array($get('selection'), [ModifierSelection::Multi, ModifierSelection::Multi->value], true);

        return $schema
            ->columns(6)
            ->components([
                TextInput::make('name')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The heading in the POS options dialog, e.g. Protein.')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(2),
                Select::make('selection')
                    ->label('Guests choose')
                    ->options(ModifierSelection::class)
                    ->default(ModifierSelection::Single)
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Choose one starts on the first option. Choose any starts with none.')
                    ->live()
                    ->required()
                    ->columnSpan(2),
                TextInput::make('max_select')
                    ->label('Maximum choices')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(20)
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Leave empty for no limit.')
                    ->visible($multi),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false),
                Repeater::make('modifiers')
                    ->label('Options')
                    ->columnSpanFull()
                    ->addActionLabel('Add an option')
                    ->reorderable()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->table([
                        TableColumn::make('Option')->alignment(Alignment::Start),
                        TableColumn::make('Price change')->width('11rem'),
                        TableColumn::make('Active')->alignment(Alignment::Center)->width('6rem'),
                    ])
                    ->schema([
                        Hidden::make('id'),
                        TextInput::make('name')
                            ->hiddenLabel()
                            ->required()
                            ->maxLength(60),
                        TextInput::make('price_delta')
                            ->hiddenLabel()
                            ->prefix(fn (): string => SaveThroughAction::currency())
                            ->default('0')
                            ->regex('/^-?\d{1,7}(\.\d{1,2})?$/')
                            ->validationMessages(['regex' => 'e.g. 350, or -150 for less.'])
                            ->required(),
                        Toggle::make('is_active')
                            ->hiddenLabel()
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['modifiers' => fn ($q) => $q->where('is_active', true)])->withCount('dishes'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (ModifierGroup $record): string => $record->modifiers->map(fn (Modifier $m): string => self::optionLabel($m))->implode(', '))
                    ->wrap(),
                TextColumn::make('selection')
                    ->label('Guests choose')
                    ->badge()
                    ->icon(fn (ModifierSelection $state): Heroicon => $state === ModifierSelection::Multi ? Heroicon::OutlinedSquares2x2 : Heroicon::OutlinedStop)
                    ->color(fn (ModifierSelection $state): string => $state === ModifierSelection::Multi ? 'info' : 'gray'),
                TextColumn::make('dishes_count')
                    ->label('Dishes')
                    ->badge()
                    ->color('primary'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('selection')->label('Guests choose')->options(ModifierSelection::class),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                // Inventory (F15): the options' recipes, only while the module is on.
                ...(Modules::enabled('Inventory') ? [RecipeLinks::options()] : []),
                EditAction::make()
                    ->modalWidth('3xl')
                    ->mutateRecordDataUsing(fn (array $data, ModifierGroup $record): array => [
                        ...$data,
                        'modifiers' => $record->modifiers()->get()->map(fn (Modifier $m): array => [
                            'id' => $m->getKey(),
                            'name' => $m->name,
                            'price_delta' => $m->price_delta,
                            'is_active' => $m->is_active,
                        ])->all(),
                    ])
                    ->using(fn (ModifierGroup $record, array $data): ModifierGroup => self::save($record, $data)),
            ]);
    }

    /** "Egg −150", "Cheese +250", "Chicken" */
    public static function optionLabel(Modifier $modifier): string
    {
        $delta = (float) $modifier->price_delta;

        return $modifier->name.($delta === 0.0 ? '' : ' '.($delta > 0 ? '+' : '−').rtrim(rtrim(ltrim($modifier->price_delta, '-'), '0'), '.'));
    }

    /** @param array<string, mixed> $data */
    public static function save(?ModifierGroup $group, array $data): ModifierGroup
    {
        $data['modifiers'] = array_values($data['modifiers'] ?? []);

        /** @var array{name: string, selection: string|ModifierSelection, min_select?: ?int, max_select?: ?int, sort?: int, is_active?: bool, modifiers: list<array{id?: ?string, name: string, price_delta: string|int|float|null, is_default?: bool, is_active?: bool}>} $data */
        return SaveThroughAction::inModal(fn (User $by): ModifierGroup => app(SaveModifierGroup::class)->handle($group, $data, $by), 'The option group can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageOptionGroups::route('/')];
    }
}
