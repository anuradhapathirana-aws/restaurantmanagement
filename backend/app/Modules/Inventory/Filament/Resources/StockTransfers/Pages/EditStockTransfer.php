<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockTransfer;
use App\Modules\Inventory\Actions\SaveStockTransfer;
use App\Modules\Inventory\Actions\SendStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use App\Modules\Inventory\Filament\StockDocumentActions;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** A transfer request: change it, send it (the stock leaves the source) or cancel it. */
class EditStockTransfer extends EditRecord
{
    protected static string $resource = StockTransferResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->getRecord();

        return [...$data, 'lines' => StockTransferRows::fromRecord($transfer)];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StockTransfer $record */
        return SaveThroughAction::onPage(fn (User $by): StockTransfer => app(SaveStockTransfer::class)->handle($record, StockTransferRows::toAction($data), $by));
    }

    protected function getHeaderActions(): array
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->getRecord();

        return [
            Action::make('send')
                ->label('Send')
                ->icon(Heroicon::OutlinedTruck)
                ->color('success')
                ->modalHeading('Send this transfer?')
                ->modalDescription('Confirm what is actually going; enter 0 for an item you can\'t send. The stock leaves '.$transfer->fromLocation->name.' now.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Send')
                ->fillForm(function (): array {
                    // What is on the screen is what gets sent: save the request first.
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    return ['lines' => StockTransferRows::confirmRows($this->record(), 'qty_requested')];
                })
                ->schema([StockTransferRows::confirmRepeater('Asked for', 'Send')])
                ->action(function (array $data): void {
                    $sent = SaveThroughAction::inModal(fn (User $by): StockTransfer => app(SendStockTransfer::class)
                        ->handle($this->record(), StockTransferRows::confirmed($data), $by), 'The transfer can\'t be sent.');

                    Notification::make()->title("{$sent->number} sent.")->success()->send();
                    $this->redirect(StockTransferResource::getUrl('view', ['record' => $sent]));
                }),
            StockDocumentActions::cancel($this, 'Cancel this transfer?', 'Nothing is moved. It keeps its number and stays in the list as cancelled.',
                fn (User $by) => app(CancelStockTransfer::class)->handle($this->record(), $by)),
        ];
    }

    private function record(): StockTransfer
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->getRecord();

        return $transfer;
    }
}
