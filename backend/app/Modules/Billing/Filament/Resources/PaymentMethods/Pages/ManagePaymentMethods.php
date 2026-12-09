<?php

namespace App\Modules\Billing\Filament\Resources\PaymentMethods\Pages;

use App\Modules\Billing\Filament\Resources\PaymentMethods\PaymentMethodResource;
use App\Modules\Billing\Models\PaymentMethod;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentMethods extends ManageRecords
{
    protected static string $resource = PaymentMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a payment method')
                ->modalWidth('2xl')
                ->using(fn (array $data): PaymentMethod => PaymentMethodResource::save(null, $data)),
        ];
    }
}
