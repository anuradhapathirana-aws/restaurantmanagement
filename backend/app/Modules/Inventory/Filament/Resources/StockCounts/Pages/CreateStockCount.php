<?php

namespace App\Modules\Inventory\Filament\Resources\StockCounts\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\StartStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\StockCountResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** "Start a count": freezes what is expected now, then opens the count sheet. */
class CreateStockCount extends CreateRecord
{
    protected static string $resource = StockCountResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Start a count';

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return SaveThroughAction::onPage(fn (User $by): StockCount => app(StartStockCount::class)->handle([
            'stock_location_id' => (string) ($data['stock_location_id'] ?? ''),
            'scope' => (string) (is_object($data['scope'] ?? null) ? $data['scope']->value : ($data['scope'] ?? '')),
            'stock_category_id' => StockDocumentForm::blank($data['stock_category_id'] ?? null),
            'stock_item_ids' => array_values(array_map('strval', (array) ($data['stock_item_ids'] ?? []))),
            'blind' => (bool) ($data['blind'] ?? false),
        ], $by));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Count started. Type in what is on the shelves.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
