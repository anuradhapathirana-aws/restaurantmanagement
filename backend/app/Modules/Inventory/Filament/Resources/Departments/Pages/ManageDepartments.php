<?php

namespace App\Modules\Inventory\Filament\Resources\Departments\Pages;

use App\Modules\Inventory\Filament\Resources\Departments\DepartmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageDepartments extends ManageRecords
{
    protected static string $resource = DepartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a department')
                ->modalWidth('2xl')
                ->using(fn (array $data): Model => DepartmentResource::save(null, $data)),
        ];
    }
}
