<?php

namespace App\Core\Terminals\Actions;

use App\Core\Licensing\Modules;
use App\Core\Models\DocumentSequence;
use App\Core\Models\Terminal;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Terminals: create or edit a terminal.
 * - The licence caps the number of active terminals (installation-profile §3).
 * - The bill prefix is fixed once the terminal has issued a receipt number: another
 *   terminal could otherwise take the old prefix and repeat numbers already printed.
 */
final class SaveTerminal
{
    public function __construct(private readonly Modules $modules) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(?Terminal $terminal, array $data, User $by): Terminal
    {
        $terminal ??= new Terminal;

        return DB::transaction(function () use ($terminal, $data, $by): Terminal {
            $wasActive = $terminal->exists && $terminal->getOriginal('is_active');
            $terminal->fill($data);

            if ($terminal->is_active && ! $wasActive) {
                $this->checkLicenceAllowsAnother();
            }

            if ($terminal->exists && $terminal->isDirty('bill_prefix')) {
                $this->moveReceiptSequence($terminal);
            }

            $event = $terminal->exists ? 'updated' : 'created';
            $changes = $terminal->getDirty();
            $terminal->save();

            activity('terminals')->performedOn($terminal)->causedBy($by)->event($event)
                ->withProperties(['changes' => $changes])
                ->log("{$terminal->code} {$event}");

            return $terminal;
        });
    }

    /** @throws ValidationException */
    private function checkLicenceAllowsAnother(): void
    {
        $licence = $this->modules->licence();
        if (! $licence->isValid() || $licence->licence === null) {
            return;
        }

        $allowed = $licence->licence->terminals;
        if (Terminal::query()->where('is_active', true)->lockForUpdate()->count() >= $allowed) {
            throw ValidationException::withMessages([
                'is_active' => 'The licence allows '.$allowed.' active '.Str::plural('terminal', $allowed).'. Switch another one off, or ask your IT company for more.',
            ]);
        }
    }

    /** The terminal has taken a receipt number, so its bill prefix is fixed. */
    public static function billPrefixLocked(Terminal $terminal): bool
    {
        return self::receiptSequence($terminal)->where('next_number', '>', 1)->exists();
    }

    /** @return Builder<DocumentSequence> */
    private static function receiptSequence(Terminal $terminal): Builder
    {
        return DocumentSequence::query()
            ->where('doc_type', DocumentType::Receipt->value)
            ->where('scope_type', DocumentType::Receipt->scopeType())
            ->where('scope_id', $terminal->getKey());
    }

    /** @throws ValidationException */
    private function moveReceiptSequence(Terminal $terminal): void
    {
        $sequence = self::receiptSequence($terminal)->lockForUpdate()->first();

        if ($sequence === null) {
            return;
        }

        if ($sequence->next_number > 1) {
            throw ValidationException::withMessages([
                'bill_prefix' => 'This terminal has already printed receipts, so its bill prefix can\'t change.',
            ]);
        }

        $sequence->forceFill(['prefix' => "{$terminal->bill_prefix}-"])->save();
    }
}
