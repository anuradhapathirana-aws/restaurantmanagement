<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages;

use App\Modules\Inventory\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use Filament\Resources\Pages\ViewRecord;

/** A posted or cancelled GRN, read-only. */
class ViewGoodsReceipt extends ViewRecord
{
    protected static string $resource = GoodsReceiptResource::class;
}
