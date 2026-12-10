<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages;

use App\Modules\Inventory\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGoodsReceipts extends ListRecords
{
    protected static string $resource = GoodsReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Receive goods'),
        ];
    }
}
