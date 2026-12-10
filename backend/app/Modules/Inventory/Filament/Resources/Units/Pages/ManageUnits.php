<?php

namespace App\Modules\Inventory\Filament\Resources\Units\Pages;

use App\Modules\Inventory\Filament\Resources\Units\UnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageUnits extends ManageRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a unit')
                ->modalWidth('2xl')
                ->using(fn (array $data): Model => UnitResource::save(null, $data)),
        ];
    }
}
