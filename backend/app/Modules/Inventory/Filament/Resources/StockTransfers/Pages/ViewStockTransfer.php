<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\ReceiveStockTransfer;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** A sent, received or cancelled transfer, read-only. A sent one can be received here (inventory.transfer_receive). */
class ViewStockTransfer extends ViewRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->getRecord();

        return [
            Action::make('receive')
                ->label('Receive')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('success')
                ->visible(fn (): bool => $transfer->status === TransferStatus::Sent)
                ->authorize(fn (): bool => (bool) auth()->user()?->can('inventory.transfer_receive'))
                ->modalHeading('Receive this transfer?')
                ->modalDescription('Count what arrived at '.$transfer->toLocation->name.'. Any difference from what was sent is recorded as a transfer difference.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Receive')
                ->fillForm(fn (): array => ['lines' => StockTransferRows::confirmRows($transfer, 'qty_sent')])
                ->schema([StockTransferRows::confirmRepeater('Sent', 'Received')])
                ->action(function (array $data) use ($transfer): void {
                    $received = SaveThroughAction::inModal(fn (User $by): StockTransfer => app(ReceiveStockTransfer::class)
                        ->handle($transfer, StockTransferRows::confirmed($data), $by), 'The transfer can\'t be received.');

                    Notification::make()->title("{$received->number} received.")->success()->send();
                    $this->redirect(StockTransferResource::getUrl('view', ['record' => $received]));
                }),
        ];
    }
}
