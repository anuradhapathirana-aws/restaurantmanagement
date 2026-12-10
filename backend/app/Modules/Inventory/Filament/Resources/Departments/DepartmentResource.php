<?php

namespace App\Modules\Inventory\Filament\Resources\Departments;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveDepartment;
use App\Modules\Inventory\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Modules\Inventory\Models\Department;
use App\Modules\Menu\Filament\SaveThroughAction;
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

/**
 * Admin → Inventory → Departments: the cost centres a department issue goes to (Housekeeping,
 * Front office, Staff meals, Maintenance). A short list, so no filters.
 */
class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Departments';

    protected static ?int $navigationSort = 33;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, 'Short, in capitals: HSK.')
                    ->required()
                    ->maxLength(20),
                TextInput::make('name')
                    ->required()
                    ->maxLength(60)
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
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (Department $record): string => $record->code),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (Department $record, array $data): Department => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Department $department, array $data): Department
    {
        /** @var array{code: string, name: string, is_active?: bool} $data */
        return SaveThroughAction::inModal(fn (User $by): Department => app(SaveDepartment::class)->handle($department, $data, $by), 'The department can\'t be saved.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
