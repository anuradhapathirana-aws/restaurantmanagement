<?php

namespace App\Modules\Inventory\Filament;

use App\Models\User;
use App\Modules\Inventory\Support\StockApprovals;
use App\Modules\Menu\Filament\SaveThroughAction;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The header buttons of an open stock document. Post on an edit page saves the form first, so what
 * is on the screen is what gets posted, then opens the posted document read-only. When the
 * document is worth more than its approval threshold and the person posting isn't a manager,
 * the Post pop-up asks for a manager's PIN and a reason (F14 D1).
 */
final class StockDocumentActions
{
    /**
     * @param  Closure(User, ?string $pin, ?string $reason): Model  $post
     * @param  (Closure(User): bool)|null  $needsPin  whether the pop-up asks for a manager's PIN
     */
    public static function post(EditRecord|ViewRecord $page, string $heading, string $description, Closure $post, ?Closure $needsPin = null): Action
    {
        $asksPin = fn (): bool => $needsPin !== null && $needsPin(self::user());

        return Action::make('post')
            ->label('Post')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading($heading)
            ->modalDescription(fn (): string => $asksPin() ? $description.' It is worth more than the limit, so a manager must approve it.' : $description)
            ->modalSubmitActionLabel('Post')
            ->schema(fn (): array => $asksPin() ? [
                TextInput::make('pin')
                    ->label('Manager PIN')
                    ->password()
                    ->revealable(false)
                    ->required()
                    ->regex('/^\d{4,6}$/')
                    ->validationMessages(['regex' => StockApprovals::WRONG_PIN]),
                TextInput::make('approval_reason')
                    ->label('Why the manager approves it')
                    ->required()
                    ->maxLength(250),
            ] : [])
            ->action(function (array $data) use ($page, $post): void {
                if ($page instanceof EditRecord) {
                    $page->save(shouldRedirect: false, shouldSendSavedNotification: false);
                }
                $document = self::run(fn (User $by): Model => $post($by, $data['pin'] ?? null, $data['approval_reason'] ?? null), 'It can\'t be posted.', array_key_exists('pin', $data));

                Notification::make()->title($document->getAttribute('number').' posted.')->success()->send();
                $page->redirect($page->getResource()::getUrl('view', ['record' => $document]));
            });
    }

    /** @param  Closure(User): Model  $cancel */
    public static function cancel(EditRecord|ViewRecord $page, string $heading, string $description, Closure $cancel): Action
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
                $document = self::run($cancel, 'It can\'t be cancelled.');

                Notification::make()->title($document->getAttribute('number').' cancelled.')->success()->send();
                $page->redirect($page->getResource()::getUrl('view', ['record' => $document]));
            });
    }

    /**
     * Runs a step through its Action: a wrong PIN or missing reason shows under its field when the
     * pop-up asks for them; any other refusal shows as a notification. Either way the pop-up stays open.
     *
     * @template T of Model
     *
     * @param  Closure(User): T  $step
     * @return T
     */
    public static function run(Closure $step, string $fallback, bool $asksPin = false): Model
    {
        try {
            return $step(self::user());
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if ($asksPin && (isset($errors['pin']) || isset($errors['approval_reason']))) {
                throw ValidationException::withMessages(collect($errors)->only(['pin', 'approval_reason'])
                    ->mapWithKeys(fn (array $messages, string $field): array => ["mountedActions.0.data.{$field}" => $messages])->all());
            }

            return SaveThroughAction::inModal(fn () => throw $e, $fallback);
        }
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
