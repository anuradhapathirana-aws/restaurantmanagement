<?php

namespace App\Core\Filament\Pages;

use App\Core\Enums\Edition;
use App\Core\Enums\InstallType;
use App\Core\Licensing\LicenceState;
use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Models\User;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Admin → About this installation (installation-profile §5): the installation profile,
 * read-only. Only the IT company changes it, with the installer. The "Unlicensed"
 * warning shows here only, never on the POS (decision D4).
 */
class AboutInstallation extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'About this installation';

    protected static ?string $title = 'About this installation';

    protected static ?string $slug = 'about';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canAccessPanel(filament()->getCurrentOrDefaultPanel()) && ! $user->isStorekeeperOnly();
    }

    public function content(Schema $schema): Schema
    {
        $modules = app(Modules::class);
        $check = $modules->licence();
        $licence = $check->licence;
        $edition = Edition::tryFrom((string) config('pos.edition'));
        $installType = InstallType::tryFrom((string) config('pos.install_type'));
        $activeTerminals = Terminal::query()->where('is_active', true)->count();

        $optional = $modules->optional();

        return $schema->components([
            ...$this->licenceWarning($check->state, $check->problem, $modules),
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Section::make('Installation')
                    ->icon(Heroicon::OutlinedServerStack)
                    ->schema([
                        TextEntry::make('edition')->state($edition?->getLabel() ?? (string) config('pos.edition'))->badge()->color('primary'),
                        TextEntry::make('install_type')->label('Install type')->state($installType?->getLabel() ?? (string) config('pos.install_type')),
                        TextEntry::make('mode')->label('Server')->state(config('app.mode', 'edge') === 'cloud' ? 'Cloud node' : 'Hotel server'),
                        TextEntry::make('terminals')
                            ->label('Active terminals')
                            ->state($licence !== null ? "{$activeTerminals} of {$licence->terminals}" : (string) $activeTerminals),
                    ])
                    ->columns(2),
                Section::make('Licence')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->schema([
                        TextEntry::make('licence_state')
                            ->label('Status')
                            ->badge()
                            ->state(match ($check->state) {
                                LicenceState::Valid => 'Valid',
                                LicenceState::Missing => 'No licence',
                                LicenceState::Invalid => 'Not valid',
                            })
                            ->color($check->isValid() ? 'success' : 'danger'),
                        TextEntry::make('client')->label('Licensed to')->state($licence?->client)->placeholder('—'),
                        TextEntry::make('installation_id')->label('Installation ID')->state($licence?->installationId)->fontFamily('mono')->placeholder('—')->copyable(),
                        TextEntry::make('support')
                            ->label('Support')
                            ->state(match (true) {
                                $licence === null => null,
                                $licence->supportUntil === null => 'No end date',
                                $licence->supportEnded() => 'Ended on '.$licence->supportUntil->format('j M Y'),
                                default => 'Until '.$licence->supportUntil->format('j M Y'),
                            })
                            ->color($licence?->supportEnded() ? 'danger' : null)
                            ->hintIcon($licence?->supportEnded() ? Heroicon::OutlinedInformationCircle : null, 'The system keeps working; only updates stop.')
                            ->placeholder('—'),
                    ])
                    ->columns(2),
                Section::make('Modules')
                    ->icon(Heroicon::OutlinedPuzzlePiece)
                    ->description('A module runs when it is switched on here and the licence includes it.')
                    ->schema([
                        TextEntry::make('modules_on')
                            ->label('On')
                            ->state(array_map('ucfirst', array_keys(array_filter($optional))))
                            ->badge()
                            ->color('success')
                            ->placeholder('None'),
                        TextEntry::make('modules_off')
                            ->label('Off')
                            ->state(array_map('ucfirst', array_keys(array_filter($optional, fn (bool $on): bool => ! $on))))
                            ->badge()
                            ->color('gray')
                            ->placeholder('None'),
                    ]),
            ]),
        ]);
    }

    /** @return list<Callout> */
    private function licenceWarning(LicenceState $state, ?string $problem, Modules $modules): array
    {
        if ($state === LicenceState::Valid) {
            return [];
        }

        $allowed = $state === LicenceState::Missing && in_array(true, $modules->optional(), true);

        return [
            Callout::make('Unlicensed')
                ->danger()
                ->description(match (true) {
                    $allowed => 'There is no licence file. This is allowed on a development computer, where every switched-on module runs.',
                    $state === LicenceState::Missing => 'There is no licence file, so the optional modules are off. The POS keeps working. Ask your IT company for the licence.',
                    default => 'The licence file is not valid ('.($problem ?? 'unknown problem').'), so the optional modules are off. The POS keeps working. Ask your IT company for a new licence.',
                }),
        ];
    }
}
