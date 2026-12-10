<?php

namespace App\Modules\Inventory\Filament\Clusters\StockReports;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Inventory → Reports (inventory-plan §9.1): one sidebar entry, with the stock reports as tabs
 * along the top. The stock card of one item is a tab of that item (StockItemCard).
 */
class StockReportsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $clusterBreadcrumb = 'Stock reports';

    protected static ?string $slug = 'inventory/reports';

    protected static ?int $navigationSort = 25;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
