<?php

namespace App\Modules\Inventory\Filament\Resources\Suppliers\Pages;

use App\Modules\Inventory\Filament\Resources\Suppliers\SupplierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageSuppliers extends ManageRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a supplier')
                ->modalWidth('2xl')
                ->using(fn (array $data): Model => SupplierResource::save(null, $data)),
        ];
    }
}
