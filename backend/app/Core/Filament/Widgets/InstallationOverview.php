<?php

namespace App\Core\Filament\Widgets;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Filament\Pages\AboutInstallation;
use App\Core\Filament\Resources\Outlets\OutletResource;
use App\Core\Filament\Resources\Printers\PrinterResource;
use App\Core\Filament\Resources\ScheduledChanges\ScheduledChangeResource;
use App\Core\Filament\Resources\Terminals\TerminalResource;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\ScheduledChange;
use App\Core\Models\Terminal;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard: the installation at a glance. Each card links to its screen when the
 * user may open it. Counts only; no polling (the dashboard is not a live monitor).
 */
class InstallationOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    /** Not for a storekeeper, who sees the Inventory group only. */
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ! $user->isStorekeeperOnly();
    }

    protected function getColumns(): int
    {
        return 5;
    }

    protected function getStats(): array
    {
        $active = Terminal::query()->where('is_active', true);
        $activeCount = (clone $active)->count();
        $paired = (clone $active)->whereNotNull('paired_at')->count();
        $seenRecently = (clone $active)->where('last_seen_at', '>=', now()->subMinutes(10))->count();

        $printers = Printer::query()->where('is_active', true)->count();
        $printerErrors = Printer::query()->where('is_active', true)->where('last_error_at', '>=', now()->subDay())->count();

        $pending = ScheduledChange::query()->where('status', ScheduledChangeStatus::Pending);
        $nextChange = (clone $pending)->min('apply_at');
        $failed = ScheduledChange::query()->where('status', ScheduledChangeStatus::Failed)->count();

        $licence = app(Modules::class)->licence();

        return [
            Stat::make('Terminals paired', "{$paired} of {$activeCount}")
                ->icon(Heroicon::OutlinedComputerDesktop)
                ->description("{$seenRecently} seen in the last 10 minutes")
                ->descriptionIcon(Heroicon::Signal)
                ->color($paired === $activeCount ? 'success' : 'warning')
                ->url(TerminalResource::canAccess() ? TerminalResource::getUrl() : null),
            Stat::make('Outlets', (string) Outlet::query()->where('is_active', true)->count())
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->description('Active selling points')
                ->url(OutletResource::canAccess() ? OutletResource::getUrl() : null),
            Stat::make('Printers', (string) $printers)
                ->icon(Heroicon::OutlinedPrinter)
                ->description($printerErrors === 0 ? 'No errors today' : "{$printerErrors} with errors today")
                ->descriptionIcon($printerErrors === 0 ? Heroicon::CheckCircle : Heroicon::ExclamationTriangle)
                ->color($printerErrors === 0 ? 'success' : 'danger')
                ->url(PrinterResource::canAccess() ? PrinterResource::getUrl() : null),
            Stat::make('Scheduled changes', (string) (clone $pending)->count())
                ->icon(Heroicon::OutlinedClock)
                ->description(match (true) {
                    $failed > 0 => "{$failed} failed",
                    $nextChange !== null => 'Next: '.now()->parse($nextChange)->format('D j M, H:i'),
                    default => 'Nothing waiting',
                })
                ->color($failed > 0 ? 'danger' : 'gray')
                ->url(ScheduledChangeResource::canAccess() ? ScheduledChangeResource::getUrl() : null),
            Stat::make('Licence', $licence->isValid() ? 'Valid' : 'Unlicensed')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->description($licence->licence?->supportEnded() ? 'Support has ended' : ($licence->licence !== null ? $licence->licence->client : 'See About this installation'))
                ->color($licence->isValid() && ! $licence->licence?->supportEnded() ? 'success' : 'danger')
                ->url(AboutInstallation::getUrl()),
        ];
    }
}
