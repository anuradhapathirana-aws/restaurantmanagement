<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages;

use App\Modules\Inventory\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Resources\Pages\ViewRecord;

/** A posted or cancelled adjustment, read-only. */
class ViewStockAdjustment extends ViewRecord
{
    protected static string $resource = StockAdjustmentResource::class;
}
