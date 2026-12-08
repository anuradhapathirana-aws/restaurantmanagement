<?php

namespace App\Modules\Menu\Filament\Resources\Categories;

use App\Models\User;
use App\Modules\Menu\Actions\SaveMenuCategory;
use App\Modules\Menu\Filament\Resources\Categories\Pages\ManageCategories;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\MenuCategory;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The POS menu column's buttons (spec §2.1). Popular is not here: it is set on each dish.
 * A short list, so no filters.
 */
class CategoryResource extends Resource
{
    protected static ?string $model = MenuCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'category';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(6)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(60)
                    ->columnSpan(3),
                TextInput::make('code_digit')
                    ->label('Code digit')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The first digit of this category\'s dish codes: 1 makes 101, 102…')
                    ->regex('/^[1-9]$/')
                    ->validationMessages(['regex' => 'Use one digit from 1 to 9.'])
                    ->maxLength(1),
                TextInput::make('sort')
                    ->label('Order in the menu')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(99)
                    ->default(0)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->inline(false),
                ColorPicker::make('colour_light')
                    ->label('Colour, light theme')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'The stripe on the category button and its dish tiles.')
                    ->regex('/^#[0-9A-Fa-f]{6}$/')
                    ->required()
                    ->columnSpan(3),
                ColorPicker::make('colour_dark')
                    ->label('Colour, dark theme')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'A lighter shade that reads well on the dark theme.')
                    ->regex('/^#[0-9A-Fa-f]{6}$/')
                    ->required()
                    ->columnSpan(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (MenuCategory $record): string => $record->code_digit === null ? 'Any codes' : "Codes {$record->code_digit}xx"),
                ColorColumn::make('colour_light')->label('Light'),
                ColorColumn::make('colour_dark')->label('Dark'),
                TextColumn::make('items_count')
                    ->label('Dishes')
                    ->counts(['items' => fn ($q) => $q->where('is_active', true)])
                    ->badge()
                    ->color('primary'),
                TextColumn::make('sort')->label('Order'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (MenuCategory $record, array $data): MenuCategory => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?MenuCategory $category, array $data): MenuCategory
    {
        /** @var array{name: string, code_digit?: ?string, colour_light: string, colour_dark: string, sort?: int, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): MenuCategory => app(SaveMenuCategory::class)->handle($category, $data, $by), 'The category can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
