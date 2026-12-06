<?php

namespace App\Core\Terminals\Actions;

use App\Core\Models\Terminal;
use App\Models\User;

/**
 * Admin → Terminals → "Pair a device": a one-time 6-digit code, valid for
 * pos.terminals.pairing_code_minutes. Only an HMAC of the code is stored.
 */
final class GeneratePairingCode
{
    public function handle(Terminal $terminal, ?User $by = null): string
    {
        do {
            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
            $hash = self::hash($code);
        } while (Terminal::withTrashed()->where('pairing_code_hash', $hash)->exists());

        // A stale copy could skip saving an expiry that looks unchanged; start from the stored row.
        $terminal->refresh()->forceFill([
            'pairing_code_hash' => $hash,
            'pairing_code_expires_at' => now()->addMinutes((int) config('pos.terminals.pairing_code_minutes')),
        ])->save();

        activity('terminals')->performedOn($terminal)->causedBy($by)->event('pairing_code')
            ->log("Pairing code made for {$terminal->code}");

        return $code;
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
