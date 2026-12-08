<?php

namespace App\Modules\Menu\Filament\Resources\OptionGroups\Pages;

use App\Modules\Menu\Filament\Resources\OptionGroups\OptionGroupResource;
use App\Modules\Menu\Models\ModifierGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageOptionGroups extends ManageRecords
{
    protected static string $resource = OptionGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add an option group')
                ->modalWidth('3xl')
                ->using(fn (array $data): ModifierGroup => OptionGroupResource::save(null, $data)),
        ];
    }
}
