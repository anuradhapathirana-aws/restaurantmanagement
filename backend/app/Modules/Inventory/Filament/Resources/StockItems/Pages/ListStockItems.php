<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems\Pages;

use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockItems extends ListRecords
{
    protected static string $resource = StockItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a stock item'),
        ];
    }
}
