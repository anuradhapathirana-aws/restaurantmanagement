<?php

namespace App\Modules\Tables\Filament\Resources\FloorSections\Pages;

use App\Modules\Tables\Filament\Resources\FloorSections\FloorSectionResource;
use App\Modules\Tables\Models\FloorSection;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFloorSections extends ManageRecords
{
    protected static string $resource = FloorSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a section')
                ->modalWidth('2xl')
                ->using(fn (array $data): FloorSection => FloorSectionResource::save(null, $data)),
        ];
    }
}
