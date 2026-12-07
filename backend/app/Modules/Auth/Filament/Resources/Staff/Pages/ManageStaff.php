<?php

namespace App\Modules\Auth\Filament\Resources\Staff\Pages;

use App\Models\User;
use App\Modules\Auth\Filament\Resources\Staff\StaffResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStaff extends ManageRecords
{
    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a staff member')
                ->modalWidth('3xl')
                ->using(fn (array $data): User => StaffResource::save(null, $data)),
        ];
    }
}
