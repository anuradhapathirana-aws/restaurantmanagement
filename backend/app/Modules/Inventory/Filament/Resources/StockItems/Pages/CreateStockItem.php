<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockItem;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockItem extends CreateRecord
{
    protected static string $resource = StockItemResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): StockItem => app(SaveStockItem::class)->handle(null, StockItemForm::toAction($data), $by));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
