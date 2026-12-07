<?php

namespace App\Modules\Menu\Filament\Resources\Categories\Pages;

use App\Modules\Menu\Filament\Resources\Categories\CategoryResource;
use App\Modules\Menu\Models\MenuCategory;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategories extends ManageRecords
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a category')
                ->modalWidth('2xl')
                ->using(fn (array $data): MenuCategory => CategoryResource::save(null, $data)),
        ];
    }
}
