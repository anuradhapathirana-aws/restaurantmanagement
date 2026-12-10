<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Saves the adjustment as a draft (it gets its number), then opens it, where it can be posted. */
class CreateStockAdjustment extends CreateRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected static bool $canCreateAnother = false;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): StockAdjustment => app(SaveStockAdjustment::class)->handle(null, StockAdjustmentRows::toAction($data), $by));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Draft saved. Check it, then post it to change the stock.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
