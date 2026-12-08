<?php

namespace App\Modules\Billing\Filament\Resources\Reasons\Pages;

use App\Modules\Billing\Filament\Resources\Reasons\ReasonResource;
use App\Modules\Billing\Models\Reason;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReasons extends ManageRecords
{
    protected static string $resource = ReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a reason')
                ->modalWidth('2xl')
                ->using(fn (array $data): Reason => ReasonResource::save(null, $data)),
        ];
    }
}
