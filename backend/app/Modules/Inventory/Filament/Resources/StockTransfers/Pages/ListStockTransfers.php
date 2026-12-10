<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers\Pages;

use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockTransfers extends ListRecords
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a transfer'),
        ];
    }
}
