<?php

namespace App\Core\Filament\Resources\Printers\Pages;

use App\Core\Filament\Resources\Printers\PrinterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePrinters extends ManageRecords
{
    protected static string $resource = PrinterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add a printer')->modalWidth('2xl'),
        ];
    }
}
