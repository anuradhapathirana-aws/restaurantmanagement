<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockAdjustment;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Modules\Inventory\Filament\StockDocumentActions;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** A draft adjustment: change it, post it (changes the stock) or cancel it. */
class EditStockAdjustment extends EditRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockAdjustment $adjustment */
        $adjustment = $this->getRecord();

        return [...$data, 'lines' => StockAdjustmentRows::fromRecord($adjustment)];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StockAdjustment $record */
        return SaveThroughAction::onPage(fn (User $by): StockAdjustment => app(SaveStockAdjustment::class)->handle($record, StockAdjustmentRows::toAction($data), $by));
    }

    protected function getHeaderActions(): array
    {
        return [
            StockDocumentActions::post($this, 'Post this adjustment?', 'The stock changes now. A posted adjustment can\'t be changed: a mistake is fixed with a correction.',
                fn (User $by, ?string $pin, ?string $reason) => app(PostStockAdjustment::class)->handle($this->record(), $by, $pin, $reason),
                fn (User $by): bool => app(PostStockAdjustment::class)->needsApproval($this->record(), $by)),
            StockDocumentActions::cancel($this, 'Cancel this adjustment?', 'The stock doesn\'t change. It keeps its number and stays in the list as cancelled.',
                fn (User $by) => app(CancelStockAdjustment::class)->handle($this->record(), $by)),
        ];
    }

    private function record(): StockAdjustment
    {
        /** @var StockAdjustment $stockAdjustment */
        $stockAdjustment = $this->getRecord();

        return $stockAdjustment;
    }
}
