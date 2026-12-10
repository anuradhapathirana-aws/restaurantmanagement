<?php

namespace App\Modules\Inventory\Filament\Resources\StockCounts\Pages;

use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\PostStockCount;
use App\Modules\Inventory\Actions\ReopenStockCount;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Filament\Resources\StockCounts\StockCountResource;
use App\Modules\Inventory\Filament\StockDocumentActions;
use App\Modules\Inventory\Models\StockCount;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * A count in review (its differences, biggest value first) or done. In review: Post
 * (inventory.count_post, with a manager's PIN above the threshold), Back to counting, or Cancel.
 */
class ViewStockCount extends ViewRecord
{
    protected static string $resource = StockCountResource::class;

    protected function getHeaderActions(): array
    {
        $inReview = fn (): bool => $this->record()->status === CountStatus::Review;
        $user = auth()->user();

        return [
            StockDocumentActions::post($this, 'Post this count?', 'Stock at '.$this->record()->location->name.' is corrected by these differences. A posted count can\'t be changed.',
                fn (User $by, ?string $pin, ?string $reason) => app(PostStockCount::class)->handle($this->record(), $by, $pin, $reason),
                fn (User $by): bool => app(PostStockCount::class)->needsApproval($this->record(), $by))
                ->visible($inReview)
                ->authorize(fn (): bool => (bool) $user?->can('inventory.count_post')),
            Action::make('reopen')
                ->label('Back to counting')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible($inReview)
                ->authorize(fn (): bool => (bool) $user?->can('inventory.count'))
                ->action(function (): void {
                    $count = StockDocumentActions::run(fn (User $by): StockCount => app(ReopenStockCount::class)->handle($this->record(), $by), 'It can\'t go back to counting.');

                    Notification::make()->title('Back to counting.')->success()->send();
                    $this->redirect(StockCountResource::getUrl('edit', ['record' => $count]));
                }),
            StockDocumentActions::cancel($this, 'Cancel this count?', 'Nothing changes in stock. It keeps its number and stays in the list as cancelled.',
                fn (User $by) => app(CancelStockCount::class)->handle($this->record(), $by))
                ->visible($inReview)
                ->authorize(fn (): bool => (bool) $user?->can('inventory.count')),
        ];
    }

    private function record(): StockCount
    {
        /** @var StockCount $count */
        $count = $this->getRecord();

        return $count;
    }
}
