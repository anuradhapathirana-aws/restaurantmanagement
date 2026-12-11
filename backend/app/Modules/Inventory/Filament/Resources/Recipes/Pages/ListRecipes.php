<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes\Pages;

use App\Modules\Inventory\Filament\Resources\Recipes\RecipeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRecipes extends ListRecords
{
    protected static string $resource = RecipeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a recipe'),
        ];
    }
}
