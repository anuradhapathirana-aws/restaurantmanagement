<?php

namespace App\Modules\Inventory\Filament\Resources\StockLocations\Pages;

use App\Modules\Inventory\Filament\Resources\StockLocations\StockLocationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageStockLocations extends ManageRecords
{
    protected static string $resource = StockLocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a location')
                ->modalWidth('2xl')
                ->using(fn (array $data): Model => StockLocationResource::save(null, $data)),
        ];
    }
}
