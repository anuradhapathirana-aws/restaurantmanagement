<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeResource;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** A first recipe for a dish, an option or a prep item. Its sales take stock from now on. */
class CreateRecipe extends CreateRecord
{
    protected static string $resource = RecipeResource::class;

    protected static bool $canCreateAnother = false;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): Recipe => app(SaveRecipe::class)->handle(
            RecipeRows::owner($data['owner_type'] ?? null, $data['owner_id'] ?? null), RecipeRows::toAction($data), $by));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Recipe saved. Its sales take stock from now on.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
