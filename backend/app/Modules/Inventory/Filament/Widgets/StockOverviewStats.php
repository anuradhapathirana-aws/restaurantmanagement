<?php

namespace App\Modules\Inventory\Filament\Widgets;

use App\Core\Filament\Resources\Outlets\OutletResource;
use App\Models\User;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\StockOnHand;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\WasteAndIssues;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Support\StockReports;
use App\Modules\Menu\Filament\Resources\Stations\StationResource;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Inventory → Overview: stock at a glance (inventory-plan §9.1). Each card links to the list or
 * report behind it when the user may open it. No polling.
 */
class StockOverviewStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    /** A few counts: shown with the page rather than in a second request. */
    protected static ?bool $isLazyLoaded = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('inventory.view');
    }

    protected function getColumns(): int
    {
        return 5;
    }

    protected function getStats(): array
    {
        $lowStock = StockReports::lowStockItems();
        $notDeducted = StockReports::notDeducted()->count();
        $openTransfers = StockReports::openTransfers();
        $days = StockReports::NOT_DEDUCTED_DAYS;

        return [
            Stat::make('Stock value', StockDocumentForm::money(StockReports::totalValue()))
                ->icon(Heroicon::OutlinedBanknotes)
                ->description('At average cost, all locations')
                ->color('primary')
                ->url(StockOnHand::canAccess() ? StockOnHand::getUrl() : null),
            Stat::make('Low stock', (string) $lowStock)
                ->icon(Heroicon::OutlinedArrowTrendingDown)
                ->description($lowStock === 0 ? 'Nothing at its reorder level' : 'At or below the reorder level')
                ->descriptionIcon($lowStock === 0 ? Heroicon::CheckCircle : Heroicon::ExclamationTriangle)
                ->color($lowStock === 0 ? 'success' : 'warning')
                ->url(StockItemResource::canAccess() ? StockItemResource::getUrl('index', ['filters' => ['low_stock' => ['value' => 1]]]) : null),
            Stat::make('Sales not deducted', (string) $notDeducted)
                ->icon(Heroicon::OutlinedReceiptRefund)
                ->description($notDeducted === 0 ? "None in the last {$days} days" : 'No stock location on the kitchen, bar or outlet')
                ->descriptionIcon($notDeducted === 0 ? Heroicon::CheckCircle : Heroicon::ExclamationTriangle)
                ->color($notDeducted === 0 ? 'success' : 'danger')
                ->url(match (true) {
                    $notDeducted > 0 && StationResource::canAccess() => StationResource::getUrl(),
                    $notDeducted > 0 && OutletResource::canAccess() => OutletResource::getUrl(),
                    default => null,
                }),
            Stat::make('Waste this week', StockDocumentForm::money(StockReports::wasteThisWeek()))
                ->icon(Heroicon::OutlinedTrash)
                ->description('Waste and damage since Monday')
                ->color('gray')
                ->url(WasteAndIssues::canAccess() ? WasteAndIssues::getUrl() : null),
            Stat::make('Open transfers', (string) $openTransfers)
                ->icon(Heroicon::OutlinedTruck)
                ->description($openTransfers === 0 ? 'Nothing on its way' : 'Asked for or on their way')
                ->color($openTransfers === 0 ? 'gray' : 'info')
                ->url(StockTransferResource::canAccess() ? StockTransferResource::getUrl() : null),
        ];
    }
}
