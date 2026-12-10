<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\SaveStockItem;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Filament\SaveThroughAction;
use BackedEnum;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** The item, its packs and its settings per location on one form, saved together by "Save changes" (SaveStockItem). */
class EditStockItem extends EditRecord
{
    protected static string $resource = StockItemResource::class;

    protected static ?string $navigationLabel = 'Details';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockItem $item */
        $item = $this->getRecord();

        return [
            ...$data,
            'packs' => StockItemForm::packRows($item),
            'locations' => StockItemForm::locationRows($item),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StockItem $record */
        return SaveThroughAction::onPage(fn (User $by): StockItem => app(SaveStockItem::class)->handle($record, StockItemForm::toAction($data), $by));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
