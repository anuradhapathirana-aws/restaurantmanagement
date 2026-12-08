<?php

namespace App\Modules\Tables\Filament\Resources\DiningTables\Pages;

use App\Modules\Tables\Filament\Resources\DiningTables\DiningTableResource;
use App\Modules\Tables\Models\DiningTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiningTables extends ManageRecords
{
    protected static string $resource = DiningTableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a table')
                ->modalWidth('2xl')
                ->using(fn (array $data): DiningTable => DiningTableResource::save(null, $data)),
        ];
    }
}
