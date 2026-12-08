<?php

namespace App\Modules\Menu\Filament\Resources\TaxRates\Pages;

use App\Modules\Menu\Filament\Resources\TaxRates\TaxRateResource;
use App\Modules\Menu\Models\TaxRate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxRates extends ManageRecords
{
    protected static string $resource = TaxRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a tax rate')
                ->modalWidth('2xl')
                ->using(fn (array $data): TaxRate => TaxRateResource::save(null, $data)),
        ];
    }
}
