<?php

namespace App\Core\Terminals\Actions;

use App\Core\Models\Terminal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A device sends the pairing code once and gets its device token.
 * Pairing again revokes the terminal's previous token, so a replaced or lost
 * device stops working.
 *
 * Codes are 6 digits. Besides the request limits (CoreServiceProvider), too many wrong
 * codes in a short time cancel every outstanding code, so guessing can't win; the
 * admin makes a new one in Admin → Terminals.
 */
final class PairTerminal
{
    public const MAX_WRONG_CODES = 20;

    public const WRONG_CODE_WINDOW_SECONDS = 600;

    private const WRONG_CODES_KEY = 'terminal-pairing:wrong-codes';

    /**
     * @return array{terminal: Terminal, token: string}
     *
     * @throws ValidationException
     */
    public function handle(string $code, string $deviceName): array
    {
        $paired = DB::transaction(function () use ($code, $deviceName): ?array {
            $terminal = Terminal::query()
                ->where('pairing_code_hash', GeneratePairingCode::hash($code))
                ->where('pairing_code_expires_at', '>', now())
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($terminal === null) {
                return null;
            }

            $token = IssueDeviceToken::for($terminal, $deviceName);

            $terminal->forceFill([
                'pairing_code_hash' => null,
                'pairing_code_expires_at' => null,
                'paired_at' => now(),
            ])->save();

            activity('terminals')->performedOn($terminal)->event('paired')
                ->withProperties(['device' => $deviceName])
                ->log("{$terminal->code} paired");

            return ['terminal' => $terminal, 'token' => $token];
        });

        if ($paired === null) {
            $this->countWrongCode();

            throw ValidationException::withMessages([
                'code' => 'That code is not right or has expired. Make a new one in Admin → Terminals.',
            ]);
        }

        return $paired;
    }

    private function countWrongCode(): void
    {
        RateLimiter::hit(self::WRONG_CODES_KEY, self::WRONG_CODE_WINDOW_SECONDS);
        if (RateLimiter::attempts(self::WRONG_CODES_KEY) < self::MAX_WRONG_CODES) {
            return;
        }

        RateLimiter::clear(self::WRONG_CODES_KEY);
        $cancelled = Terminal::query()->whereNotNull('pairing_code_hash')
            ->update(['pairing_code_hash' => null, 'pairing_code_expires_at' => null]);

        if ($cancelled > 0) {
            activity('terminals')->event('pairing-codes-cancelled')
                ->withProperties(['codes' => $cancelled, 'wrong_codes' => self::MAX_WRONG_CODES])
                ->log('Pairing codes cancelled after too many wrong codes');
        }
    }
}
