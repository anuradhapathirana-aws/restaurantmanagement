<?php

namespace App\Modules\Menu\Filament\Resources\Dishes\Pages;

use App\Core\Licensing\Modules;
use App\Models\User;
use App\Modules\Inventory\Filament\RecipeLinks;
use App\Modules\Menu\Actions\SaveMenuItem;
use App\Modules\Menu\Filament\Resources\Dishes\DishResource;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\MenuItem;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** The dish, its outlets and its prices on one form, saved together by "Save changes" (SaveMenuItem). */
class EditDish extends EditRecord
{
    protected static string $resource = DishResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var MenuItem $item */
        $item = $this->getRecord();

        return [
            ...$data,
            'modifier_group_ids' => $item->modifierGroups()->pluck('modifier_groups.id')->all(),
            'outlets' => DishForm::outletRows($item),
            'prices' => DishForm::priceRows($item),
            ...DishForm::stockRows($item),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var MenuItem $record */
        return SaveThroughAction::onPage(fn (User $by): MenuItem => DishForm::save($record, $data, $by));
    }

    /** Inventory (F15): the dish's recipe, only while the module is on. */
    protected function getHeaderActions(): array
    {
        /** @var MenuItem $item */
        $item = $this->getRecord();

        return Modules::enabled('Inventory') ? [RecipeLinks::dish($item)] : [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
