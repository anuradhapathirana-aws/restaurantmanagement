<?php

namespace App\Modules\Menu\Filament;

use App\Core\Settings\SettingsRepository;
use App\Models\User;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu saves always go through the Menu Actions (CLAUDE.md, Admin screens).
 */
final class SaveThroughAction
{
    /**
     * In a pop-up: an Action's refusal shows as an error notification and keeps the pop-up open.
     *
     * @template T
     *
     * @param  Closure(User): T  $save
     * @return T
     */
    public static function inModal(Closure $save, string $fallback): mixed
    {
        try {
            return $save(self::user());
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();
            Notification::make()->title(is_string($message) ? $message : $fallback)->danger()->send();

            throw (new Halt)->rollBackDatabaseTransaction(false);
        }
    }

    /**
     * On a full page: an Action's refusal shows under the field it is about (data.{field}).
     *
     * @template T
     *
     * @param  Closure(User): T  $save
     * @return T
     */
    public static function onPage(Closure $save): mixed
    {
        try {
            return $save(self::user());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])
                ->all());
        }
    }

    /** "LKR" (locale.currency_symbol), for price columns and fields. */
    public static function currency(): string
    {
        return (string) app(SettingsRepository::class)->for()->string('locale.currency_symbol');
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
