<?php

namespace App\Modules\Inventory\Filament;

use App\Models\User;
use App\Modules\Menu\Filament\SaveThroughAction;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * The header buttons of a draft stock document. Post saves the form first, so what is on the
 * screen is what gets posted, then opens the posted document read-only.
 */
final class StockDocumentActions
{
    /** @param  Closure(User): Model  $post */
    public static function post(EditRecord $page, string $heading, string $description, Closure $post): Action
    {
        return Action::make('post')
            ->label('Post')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalSubmitActionLabel('Post')
            ->action(function () use ($page, $post): void {
                $page->save(shouldRedirect: false, shouldSendSavedNotification: false);
                $document = SaveThroughAction::inModal($post, 'It can\'t be posted.');

                Notification::make()->title($document->getAttribute('number').' posted.')->success()->send();
                $page->redirect($page->getResource()::getUrl('view', ['record' => $document]));
            });
    }

    /** @param  Closure(User): Model  $cancel */
    public static function cancel(EditRecord $page, string $heading, string $description, Closure $cancel): Action
    {
        return Action::make('cancelDocument')
            ->label('Cancel')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalSubmitActionLabel('Cancel it')
            ->modalCancelActionLabel('Keep it')
            ->action(function () use ($page, $cancel): void {
                $document = SaveThroughAction::inModal($cancel, 'It can\'t be cancelled.');

                Notification::make()->title($document->getAttribute('number').' cancelled.')->success()->send();
                $page->redirect($page->getResource()::getUrl('view', ['record' => $document]));
            });
    }
}
