<?php

namespace App\Modules\Menu\Filament\Resources\Stations\Pages;

use App\Modules\Menu\Filament\Resources\Stations\StationResource;
use App\Modules\Menu\Models\Station;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStations extends ManageRecords
{
    protected static string $resource = StationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a station')
                ->modalWidth('2xl')
                ->using(fn (array $data): Station => StationResource::save(null, $data)),
        ];
    }
}
