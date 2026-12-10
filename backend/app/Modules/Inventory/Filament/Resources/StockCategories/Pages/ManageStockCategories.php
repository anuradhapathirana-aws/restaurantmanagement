<?php

namespace App\Modules\Inventory\Filament\Resources\StockCategories\Pages;

use App\Modules\Inventory\Filament\Resources\StockCategories\StockCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageStockCategories extends ManageRecords
{
    protected static string $resource = StockCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a category')
                ->modalWidth('2xl')
                ->using(fn (array $data): Model => StockCategoryResource::save(null, $data)),
        ];
    }
}
