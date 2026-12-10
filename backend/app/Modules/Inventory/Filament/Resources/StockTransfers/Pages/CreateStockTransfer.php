<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Saves the transfer as a request (it gets its number), then opens it, where it can be sent. */
class CreateStockTransfer extends CreateRecord
{
    protected static string $resource = StockTransferResource::class;

    protected static bool $canCreateAnother = false;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): StockTransfer => app(SaveStockTransfer::class)->handle(null, StockTransferRows::toAction($data), $by));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Transfer saved. Send it when the stock leaves.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
