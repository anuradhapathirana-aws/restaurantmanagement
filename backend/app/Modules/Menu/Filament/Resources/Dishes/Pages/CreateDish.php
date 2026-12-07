<?php

namespace App\Modules\Menu\Filament\Resources\Dishes\Pages;

use App\Models\User;
use App\Modules\Menu\Actions\SaveMenuItem;
use App\Modules\Menu\Filament\Resources\Dishes\DishResource;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\MenuItem;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDish extends CreateRecord
{
    protected static string $resource = DishResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): MenuItem => app(SaveMenuItem::class)->handle(null, DishForm::toAction($data), $by));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
