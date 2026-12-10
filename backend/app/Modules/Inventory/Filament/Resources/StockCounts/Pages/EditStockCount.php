<?php

namespace App\Modules\Inventory\Filament\Resources\StockCounts\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\FinishStockCount;
use App\Modules\Inventory\Actions\SaveCountLines;
use App\Modules\Inventory\Filament\Resources\StockCounts\StockCountResource;
use App\Modules\Inventory\Filament\StockDocumentActions;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Filament\SaveThroughAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * The count sheet: one row per item, sorted by name. "Save changes" keeps what is typed so far;
 * "Finish counting" saves it and opens the differences for review. A blind count hides the
 * expected quantities here.
 */
class EditStockCount extends EditRecord
{
    protected static string $resource = StockCountResource::class;

    public function getTitle(): string
    {
        return "Count {$this->record()->number} at {$this->record()->location->name}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $count = $this->record();

        return [...$data, 'lines' => $count->lines()->with('stockItem.baseUnit')->get()->sortBy('stockItem.name')
            ->map(fn (StockCountLine $line): array => [
                'id' => (string) $line->getKey(),
                'item' => "{$line->stockItem->name} ({$line->stockItem->code})",
                'expected' => $count->blind ? 'Hidden' : StockLedger::trim($line->expected_qty),
                'unit' => $line->stockItem->baseUnit->code,
                'counted_qty' => $line->counted_qty === null ? null : StockLedger::trim($line->counted_qty),
            ])->values()->all()];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StockCount $record */
        return SaveThroughAction::onPage(fn (User $by): StockCount => app(SaveCountLines::class)->handle($record, self::counted($data), $by));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Counts saved.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('finish')
                ->label('Finish counting')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Finish counting?')
                ->modalDescription('The counts are saved and the differences open for review. Nothing changes in stock until the count is posted.')
                ->modalSubmitActionLabel('Finish counting')
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $count = StockDocumentActions::run(fn (User $by): StockCount => app(FinishStockCount::class)->handle($this->record(), $by), 'Counting can\'t finish.');

                    Notification::make()->title('Counted. Check the differences, then post them.')->success()->send();
                    $this->redirect(StockCountResource::getUrl('view', ['record' => $count]));
                }),
            StockDocumentActions::cancel($this, 'Cancel this count?', 'Nothing changes in stock. It keeps its number and stays in the list as cancelled.',
                fn (User $by) => app(CancelStockCount::class)->handle($this->record(), $by)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function counted(array $data): array
    {
        $counted = [];
        foreach ((array) ($data['lines'] ?? []) as $row) {
            $counted[(string) $row['id']] = isset($row['counted_qty']) ? (string) $row['counted_qty'] : null;
        }

        return $counted;
    }

    private function record(): StockCount
    {
        /** @var StockCount $count */
        $count = $this->getRecord();

        return $count;
    }
}
