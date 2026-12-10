<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Saves the GRN as a draft (it gets its number), then opens it, where it can be posted. */
class CreateGoodsReceipt extends CreateRecord
{
    protected static string $resource = GoodsReceiptResource::class;

    protected static bool $canCreateAnother = false;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): GoodsReceipt => app(SaveGoodsReceipt::class)->handle(null, GoodsReceiptRows::toAction($data), $by));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Draft saved. Check it, then post it to add the stock.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
