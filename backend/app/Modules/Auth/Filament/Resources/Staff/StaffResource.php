<?php

namespace App\Modules\Auth\Filament\Resources\Staff;

use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Auth\Actions\SaveStaffMember;
use App\Modules\Auth\Filament\Resources\Staff\Pages\ManageStaff;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Staff (F1): who signs in on the POS, with which role and PIN, at which outlets.
 * The photo shows on the sign-in screen and is uploaded only with the person's consent.
 * Nobody is deleted: they are switched off, which also signs them out of the POS.
 */
class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff member';

    protected static ?string $pluralModelLabel = 'staff';

    protected static ?string $slug = 'staff';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $panelRole = fn (Get $get): bool => in_array($get('role'), User::panelRoles(), true);

        return $schema
            ->columns(6)
            ->components([
                TextInput::make('name')
                    ->label('Full name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(2),
                TextInput::make('short_name')
                    ->label('Short name')
                    ->hintIcon($info, 'Shown on the rail and on tickets, e.g. Nimali. Empty = the first name.')
                    ->maxLength(30),
                Select::make('role')
                    ->hintIcon($info, 'Decides which screens the person can open and what they may do.')
                    ->options(fn (?User $record): array => self::roleOptions($record))
                    ->required(),
                TextInput::make('pin')
                    ->label('PIN')
                    ->hintIcon($info, fn (string $operation): string => $operation === 'edit'
                        ? 'Leave empty to keep the current PIN.'
                        : 'Digits only. Each person at an outlet needs their own PIN.')
                    ->password()
                    ->revealable()
                    ->regex('/^\d+$/')
                    ->validationMessages(['regex' => 'Use digits only.'])
                    ->length(fn (): int => app(SettingsRepository::class)->for()->int('security.pin_length'))
                    ->required(fn (string $operation, Get $get): bool => $operation === 'create' && in_array($get('role'), User::POS_ROLES, true))
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                TextInput::make('phone')
                    ->tel()
                    ->maxLength(30),
                TextInput::make('email')
                    ->hintIcon($info, 'Admins, managers and storekeepers sign in to the admin panel with it.')
                    ->email()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->required($panelRole)
                    ->columnSpan(2),
                TextInput::make('password')
                    ->hintIcon($info, fn (string $operation): string => $operation === 'edit'
                        ? 'Leave empty to keep the current password.'
                        : 'For the admin panel.')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->visible($panelRole)
                    ->required(fn (string $operation, Get $get): bool => $operation === 'create' && $panelRole($get))
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->columnSpan(2),
                Select::make('outlet_ids')
                    ->label('Outlets')
                    ->hintIcon($info, 'Where this person can sign in.')
                    ->multiple()
                    ->options(fn (): array => self::outletOptions())
                    ->required()
                    ->columnSpan(2),
                Select::make('default_outlet_id')
                    ->label('Main outlet')
                    ->hintIcon($info, 'The outlet the POS opens in when they sign in.')
                    ->options(fn (Get $get): array => array_intersect_key(self::outletOptions(), array_flip((array) $get('outlet_ids'))))
                    ->placeholder('The first one'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->hintIcon($info, 'Switching someone off signs them out of the POS at once.')
                    ->default(true)
                    ->inline(false),
                FileUpload::make('photo_path')
                    ->label('Photo')
                    ->hintIcon($info, 'Shown on the POS sign-in screen. Without one, the initials show.')
                    ->image()
                    // Photos only: an SVG could carry script.
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->avatar()
                    ->imageEditor()
                    ->disk('local')
                    ->directory('staff-photos')
                    ->visibility('private')
                    ->maxSize(2048)
                    ->columnSpan(2),
                Checkbox::make('photo_consent')
                    ->label('The person agreed to their photo being used on the POS.')
                    ->visible(fn (Get $get): bool => filled($get('photo_path')))
                    ->accepted()
                    ->validationMessages(['accepted' => 'Tick this to keep the photo.'])
                    ->dehydrated(false)
                    ->columnSpan(4),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['roles', 'outlets']))
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('photo_path')
                    ->label('')
                    ->disk('local')
                    ->visibility('private')
                    ->circular()
                    ->imageSize(28),
                TextColumn::make('name')
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (User $record): string => $record->shortName())
                    ->sortable(),
                TextColumn::make('role')
                    ->badge()
                    ->state(fn (User $record): ?string => $record->getRoleNames()->first())
                    ->formatStateUsing(fn (string $state): string => User::ROLE_LABELS[$state] ?? $state)
                    ->icon(fn (string $state): Heroicon => self::roleIcon($state))
                    ->color(fn (string $state): string => match ($state) {
                        'admin', 'manager' => 'primary',
                        'cashier' => 'success',
                        'reception' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('outlets.name')
                    ->label('Outlets')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('email')
                    ->copyable()
                    ->placeholder('No email'),
                TextColumn::make('pin')
                    ->label('PIN')
                    ->badge()
                    ->state(fn (User $record): string => $record->getRawOriginal('pin') === null ? 'Not set' : 'Set')
                    ->color(fn (string $state): string => $state === 'Set' ? 'success' : 'warning')
                    ->icon(fn (string $state): Heroicon => $state === 'Set' ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedExclamationTriangle),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->options(User::ROLE_LABELS)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('roles', fn (Builder $q): Builder => $q->where('name', $data['value']))
                        : $query),
                SelectFilter::make('outlet')
                    ->label('Outlet')
                    ->relationship('outlets', 'name'),
                TernaryFilter::make('pin')
                    ->label('PIN')
                    ->nullable()
                    ->trueLabel('Set')
                    ->falseLabel('Not set'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('3xl')
                    ->mutateRecordDataUsing(fn (array $data, User $record): array => [
                        ...$data,
                        'role' => $record->getRoleNames()->first(),
                        'outlet_ids' => $record->outlets->modelKeys(),
                        'photo_consent' => $record->photo_path !== null,
                        'pin' => null,
                        'password' => null,
                    ])
                    ->using(fn (User $record, array $data): User => self::save($record, $data)),
            ]);
    }

    /**
     * Save through SaveStaffMember. A refusal (PIN in use, admin role) shows as an error
     * and keeps the dialog open.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(?User $user, array $data): User
    {
        /** @var User $by */
        $by = auth()->user();

        try {
            return app(SaveStaffMember::class)->handle($user, $data, $by);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();
            Notification::make()->title(is_string($message) ? $message : 'The staff member can\'t be saved.')->danger()->send();

            throw (new Halt)->rollBackDatabaseTransaction(false);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStaff::route('/'),
        ];
    }

    /**
     * Roles this admin can give. Only an admin gives the admin role (decision D7). Reception
     * needs Rooms and kitchen/bar need Kds (hidden, not greyed).
     *
     * @return array<string, string>
     */
    private static function roleOptions(?User $record = null): array
    {
        $modules = app(Modules::class);
        $by = auth()->user();
        // A person keeps their own role in the list even while its module is off, so they
        // can still be edited or switched off.
        $current = $record?->getRoleNames()->first();

        return array_filter(User::ROLE_LABELS, fn (string $role): bool => $role === $current || match ($role) {
            'admin' => $by instanceof User && $by->hasRole('admin'),
            'reception' => $modules->isEnabled('Rooms'),
            'kitchen', 'bar' => $modules->isEnabled('Kds'),
            User::STOREKEEPER => $modules->isEnabled('Inventory'),
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, string> */
    private static function outletOptions(): array
    {
        return Outlet::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function roleIcon(string $role): Heroicon
    {
        return match ($role) {
            'admin' => Heroicon::OutlinedShieldCheck,
            'manager' => Heroicon::OutlinedStar,
            'cashier' => Heroicon::OutlinedBanknotes,
            'waiter' => Heroicon::OutlinedClipboardDocumentList,
            'reception' => Heroicon::OutlinedKey,
            'kitchen' => Heroicon::OutlinedFire,
            'bar' => Heroicon::OutlinedBeaker,
            User::STOREKEEPER => Heroicon::OutlinedArchiveBox,
            default => Heroicon::OutlinedUser,
        };
    }
}
