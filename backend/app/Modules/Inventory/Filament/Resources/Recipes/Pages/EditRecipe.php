<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveRecipe;
use App\Modules\Inventory\Actions\StopRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeOwners;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeResource;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * A recipe: Save makes the next version (the one shown here stays for audit) and opens it. An
 * earlier or stopped version opens here too; saving it makes it the active recipe again.
 */
class EditRecipe extends EditRecord
{
    protected static string $resource = RecipeResource::class;

    public function getTitle(): string|Htmlable
    {
        $recipe = $this->recipe();
        $state = $recipe->is_active ? '' : (self::isLatest($recipe) ? ' (stopped)' : ' (earlier version)');

        return 'Recipe: '.RecipeOwners::name($recipe->recipeable).$state;
    }

    public function getSubheading(): ?string
    {
        $recipe = $this->recipe();

        return RecipeOwners::kindLabel($recipe->recipeable_type)." · version {$recipe->version}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RecipeRows::fromRecord($this->recipe());
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Recipe $record */
        $saved = SaveThroughAction::onPage(fn (User $by): Recipe => app(SaveRecipe::class)->handle(
            RecipeRows::owner($record->recipeable_type, $record->recipeable_id), RecipeRows::toAction($data), $by));

        // The page goes on with the new version (Filament keeps the record it opened with).
        $this->record = $saved;

        return $saved;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return "Saved as version {$this->recipe()->version}.";
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('stop')
                ->label('Stop taking stock')
                ->icon(Heroicon::OutlinedPauseCircle)
                ->color('danger')
                ->visible(fn (): bool => $this->recipe()->is_active)
                ->requiresConfirmation()
                ->modalHeading('Stop taking stock?')
                ->modalDescription('From now on its sales take no stock. The recipe is kept; save it again to start.')
                ->modalSubmitActionLabel('Stop')
                ->action(function (): void {
                    $recipe = $this->recipe();
                    SaveThroughAction::inModal(fn (User $by) => app(StopRecipe::class)->handle(RecipeRows::owner($recipe->recipeable_type, $recipe->recipeable_id), $by), 'It can\'t be stopped.');
                    Notification::make()->title('Its sales take no stock now.')->success()->send();
                    $this->redirect($this->getResource()::getUrl('edit', ['record' => $recipe]));
                }),
        ];
    }

    private function recipe(): Recipe
    {
        /** @var Recipe $recipe */
        $recipe = $this->getRecord();

        return $recipe;
    }

    private static function isLatest(Recipe $recipe): bool
    {
        return ! Recipe::query()->where('recipeable_type', $recipe->recipeable_type)->where('recipeable_id', $recipe->recipeable_id)
            ->where('version', '>', $recipe->version)->exists();
    }
}
