<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\CancelGoodsReceipt;
use App\Modules\Inventory\Actions\PostGoodsReceipt;
use App\Modules\Inventory\Actions\SaveGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Modules\Inventory\Filament\StockDocumentActions;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** A draft GRN: change it, post it (adds the stock) or cancel it. */
class EditGoodsReceipt extends EditRecord
{
    protected static string $resource = GoodsReceiptResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var GoodsReceipt $receipt */
        $receipt = $this->getRecord();

        return [...$data, 'lines' => GoodsReceiptRows::fromRecord($receipt)];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var GoodsReceipt $record */
        return SaveThroughAction::onPage(fn (User $by): GoodsReceipt => app(SaveGoodsReceipt::class)->handle($record, GoodsReceiptRows::toAction($data), $by));
    }

    protected function getHeaderActions(): array
    {
        return [
            StockDocumentActions::post($this, 'Post this goods receipt?', 'The stock is added at these prices and the average cost is updated. A posted goods receipt can\'t be changed.',
                fn (User $by) => app(PostGoodsReceipt::class)->handle($this->record(), $by)),
            StockDocumentActions::cancel($this, 'Cancel this goods receipt?', 'No stock is added. It keeps its number and stays in the list as cancelled.',
                fn (User $by) => app(CancelGoodsReceipt::class)->handle($this->record(), $by)),
        ];
    }

    private function record(): GoodsReceipt
    {
        /** @var GoodsReceipt $goodsReceipt */
        $goodsReceipt = $this->getRecord();

        return $goodsReceipt;
    }
}
