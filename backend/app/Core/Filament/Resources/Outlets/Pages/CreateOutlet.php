<?php

namespace App\Core\Filament\Resources\Outlets\Pages;

use App\Core\Filament\Resources\Outlets\OutletResource;
use App\Core\Models\Outlet;
use App\Core\Outlets\Actions\SaveOutlet;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOutlet extends CreateRecord
{
    protected static string $resource = OutletResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return SaveOutlet::onPage(fn (): Outlet => app(SaveOutlet::class)->handle(null, $data, $user));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
