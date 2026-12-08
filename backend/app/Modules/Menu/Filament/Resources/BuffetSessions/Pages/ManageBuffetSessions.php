<?php

namespace App\Modules\Menu\Filament\Resources\BuffetSessions\Pages;

use App\Modules\Menu\Filament\Resources\BuffetSessions\BuffetSessionResource;
use App\Modules\Menu\Models\BuffetSession;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBuffetSessions extends ManageRecords
{
    protected static string $resource = BuffetSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a buffet session')
                ->modalWidth('2xl')
                ->using(fn (array $data): BuffetSession => BuffetSessionResource::save(null, $data)),
        ];
    }
}
