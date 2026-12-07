<?php

namespace App\Modules\Menu\Filament\Resources\Dishes\Pages;

use App\Modules\Menu\Filament\Resources\Dishes\DishResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDishes extends ListRecords
{
    protected static string $resource = DishResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a dish'),
        ];
    }
}
