<?php

namespace App\Core\Filament\Resources\Terminals;

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\PrinterPurpose;
use App\Core\Enums\TerminalKind;
use App\Core\Filament\Resources\Terminals\Pages\ManageTerminals;
use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Core\Terminals\Actions\GeneratePairingCode;
use App\Core\Terminals\Actions\SaveTerminal;
use App\Core\Terminals\Actions\UnpairTerminal;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The POS, front-desk, waiter and kitchen/bar screen devices (decision D1).
 * A device connects with a one-time pairing code; Unpair cuts it off at once.
 * Refresh (make a terminal reload now) comes with F13.
 */
class TerminalResource extends Resource
{
    protected static ?string $model = Terminal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;

        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')
                    ->hintIcon($info, 'Short and unique, e.g. POS-01 or FD-01.')
                    ->required()
                    ->maxLength(20)
                    ->regex('/^[A-Za-z0-9-]+$/')
                    ->validationMessages(['regex' => 'Use letters, digits and - only.'])
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper(trim($state))),
                TextInput::make('name')
                    ->hintIcon($info, 'Where it stands, e.g. front counter.')
                    ->required()
                    ->maxLength(100)
                    ->columnSpan(2),
                Select::make('kind')
                    ->label('Device type')
                    ->hintIcon($info, 'A POS till, the front desk, a waiter tablet, or a kitchen or bar screen.')
                    ->options(fn (): array => self::kindOptions())
                    ->default(TerminalKind::Pos)
                    ->required(),
                Select::make('outlet_id')
                    ->label('Outlet')
                    ->relationship('outlet', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                    ->required()
                    ->live()
                    ->columnSpan(2),
                Select::make('receipt_printer_id')
                    ->label('Receipt printer')
                    ->hintIcon($info, 'Where this terminal prints bills and receipts.')
                    ->relationship(
                        'receiptPrinter',
                        'name',
                        fn (Builder $query, Get $get): Builder => $query
                            ->where('is_active', true)
                            ->where('purpose', PrinterPurpose::Receipt)
                            ->where('outlet_id', $get('outlet_id')),
                    )
                    ->placeholder('None')
                    ->columnSpan(2),
                TextInput::make('bill_prefix')
                    ->label('Bill prefix')
                    ->hintIcon($info, 'Three letters or digits. Receipts are numbered like B01-001087.')
                    ->helperText(fn (?Terminal $record): ?string => $record !== null && SaveTerminal::billPrefixLocked($record)
                        ? 'Fixed: receipts already printed.'
                        : null)
                    ->required()
                    ->length(3)
                    ->regex('/^[A-Za-z0-9]{3}$/')
                    ->validationMessages(['regex' => 'Use 3 letters or digits.'])
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Terminal $record): bool => $record !== null && SaveTerminal::billPrefixLocked($record))
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper(trim($state))),
                TextInput::make('ticket_prefix')
                    ->label('Ticket prefix')
                    ->hintIcon($info, '1 to 3 letters or digits, unique, so tickets made offline never clash.')
                    ->required()
                    ->maxLength(3)
                    ->regex('/^[A-Za-z0-9]{1,3}$/')
                    ->validationMessages(['regex' => 'Use 1 to 3 letters or digits.'])
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper(trim($state))),
                Toggle::make('has_cash_drawer')
                    ->label('Cash drawer')
                    ->hintIcon($info, 'A cash drawer is attached: it takes cash and is counted at cash-up.')
                    ->default(true)
                    ->inline(false),
                Toggle::make('is_active')
                    ->label('Active')
                    ->hintIcon($info, 'An inactive terminal is signed out and can\'t connect.')
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('outlet'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->fontFamily('mono')
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (Terminal $record): string => $record->name)
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Device type')
                    ->badge()
                    ->icon(fn (TerminalKind $state): Heroicon => match ($state) {
                        TerminalKind::Pos => Heroicon::OutlinedComputerDesktop,
                        TerminalKind::Desk => Heroicon::OutlinedKey,
                        TerminalKind::Waiter => Heroicon::OutlinedDeviceTablet,
                        TerminalKind::Kds => Heroicon::OutlinedTv,
                    })
                    ->color('gray'),
                TextColumn::make('outlet.name')
                    ->label('Outlet'),
                TextColumn::make('bill_prefix')
                    ->label('Prefixes')
                    ->fontFamily('mono')
                    ->formatStateUsing(fn (Terminal $record): string => "{$record->bill_prefix} / {$record->ticket_prefix}")
                    ->tooltip('Bill prefix / ticket prefix'),
                TextColumn::make('paired_at')
                    ->label('Device')
                    ->badge()
                    ->state(fn (Terminal $record): string => $record->paired_at === null ? 'Not paired' : 'Paired')
                    ->color(fn (string $state): string => $state === 'Paired' ? 'success' : 'gray')
                    ->icon(fn (string $state): Heroicon => $state === 'Paired' ? Heroicon::OutlinedLink : Heroicon::OutlinedLinkSlash)
                    ->tooltip(fn (Terminal $record): ?string => $record->paired_at?->format('D j M Y, H:i')),
                TextColumn::make('last_seen_at')
                    ->label('Last seen')
                    ->since()
                    ->dateTimeTooltip('D j M Y, H:i')
                    ->placeholder('Never')
                    ->sortable(),
                TextColumn::make('settings_version')
                    ->label('Settings')
                    ->badge()
                    ->state(fn (Terminal $record): string => self::settingsState($record))
                    ->color(fn (string $state): string => match ($state) {
                        'Up to date' => 'success',
                        'Behind' => 'warning',
                        default => 'gray',
                    }),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name'),
                SelectFilter::make('kind')->label('Device type')->options(fn (): array => self::kindOptions()),
                TernaryFilter::make('paired_at')
                    ->label('Device')
                    ->nullable()
                    ->trueLabel('Paired')
                    ->falseLabel('Not paired'),
                SelectFilter::make('last_seen')
                    ->label('Last seen')
                    ->options([
                        'online' => 'Online now',
                        'today' => 'Seen today',
                        'not_today' => 'Not seen today',
                        'never' => 'Never',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::filterLastSeen($query, $data['value'] ?? null)),
                SelectFilter::make('receipt_printer_id')
                    ->label('Receipt printer')
                    ->relationship('receiptPrinter', 'name'),
                TernaryFilter::make('has_cash_drawer')->label('Cash drawer'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('pair')
                    ->label('Pair a device')
                    ->icon(Heroicon::OutlinedLink)
                    ->visible(fn (Terminal $record): bool => $record->is_active)
                    ->authorize(fn (Terminal $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Terminal $record): string => "Pair a device as {$record->code}")
                    ->modalDescription(fn (): string => 'This makes a one-time code that works for '.config('pos.terminals.pairing_code_minutes').' minutes. Enter it on the device\'s "Connect this terminal" screen. A new code replaces any earlier one.')
                    ->modalSubmitActionLabel('Make a code')
                    ->action(function (Terminal $record): void {
                        /** @var User $user */
                        $user = auth()->user();
                        $code = app(GeneratePairingCode::class)->handle($record, $user);

                        Notification::make()
                            ->title("Pairing code for {$record->code}: ".substr($code, 0, 3).' '.substr($code, 3))
                            ->body('Enter it on the device within '.config('pos.terminals.pairing_code_minutes').' minutes. It works once.')
                            ->success()
                            ->persistent()
                            ->send();
                    }),
                Action::make('unpair')
                    ->label('Unpair')
                    ->icon(Heroicon::OutlinedLinkSlash)
                    ->color('danger')
                    ->visible(fn (Terminal $record): bool => $record->paired_at !== null)
                    ->authorize(fn (Terminal $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Terminal $record): string => "Unpair {$record->code}?")
                    ->modalDescription('The device stops working at once. Use this for a lost or replaced device, then pair the new one.')
                    ->modalSubmitActionLabel('Unpair')
                    ->action(function (Terminal $record): void {
                        /** @var User $user */
                        $user = auth()->user();
                        app(UnpairTerminal::class)->handle($record, $user);

                        Notification::make()->title("{$record->code} is unpaired.")->success()->send();
                    }),
                EditAction::make()
                    ->modalWidth('3xl')
                    ->using(fn (Terminal $record, array $data): Terminal => self::save($record, $data)),
            ]);
    }

    /**
     * Save through SaveTerminal. A refusal (licence count, fixed bill prefix) shows as an
     * error and keeps the dialog open.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(?Terminal $terminal, array $data): Terminal
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            return app(SaveTerminal::class)->handle($terminal, $data, $user);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();
            Notification::make()->title(is_string($message) ? $message : 'The terminal can\'t be saved.')->danger()->send();

            // What $action->halt() does, thrown here so the method visibly never returns without a terminal.
            throw (new Halt)->rollBackDatabaseTransaction(false);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTerminals::route('/'),
        ];
    }

    /**
     * Kinds of terminal this installation can use: a front desk needs Rooms, a kitchen
     * or bar screen needs Kds (hidden, not greyed).
     *
     * @return array<string, string>
     */
    private static function kindOptions(): array
    {
        $modules = app(Modules::class);
        $options = [];
        foreach (TerminalKind::cases() as $kind) {
            $needs = match ($kind) {
                TerminalKind::Desk => 'Rooms',
                TerminalKind::Kds => 'Kds',
                default => null,
            };
            if ($needs === null || $modules->isEnabled($needs)) {
                $options[$kind->value] = $kind->getLabel();
            }
        }

        return $options;
    }

    /**
     * "Online now" = reported within five check-in intervals (pos.terminals.last_seen_every_seconds).
     *
     * @param  Builder<Terminal>  $query
     * @return Builder<Terminal>
     */
    private static function filterLastSeen(Builder $query, ?string $value): Builder
    {
        $online = now()->subSeconds(5 * (int) config('pos.terminals.last_seen_every_seconds'));

        return match ($value) {
            'online' => $query->where('last_seen_at', '>=', $online),
            'today' => $query->where('last_seen_at', '>=', today()),
            'not_today' => $query->where('last_seen_at', '<', today()),
            'never' => $query->whereNull('last_seen_at'),
            default => $query,
        };
    }

    private static function settingsState(Terminal $terminal): string
    {
        if ($terminal->settings_version === null) {
            return 'Never loaded';
        }

        // One small query per row: an installation has a handful of terminals. No static cache (Octane keeps the process).
        $current = app(CatalogVersions::class)->version((string) $terminal->outlet_id, CatalogKind::Settings);

        return $terminal->settings_version >= $current ? 'Up to date' : 'Behind';
    }
}
