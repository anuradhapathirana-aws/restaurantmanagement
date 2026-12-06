<?php

namespace App\Core\Terminals\Actions;

use App\Core\Models\Terminal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A device sends the pairing code once and gets its device token.
 * Pairing again revokes the terminal's previous token, so a replaced or lost
 * device stops working.
 */
final class PairTerminal
{
    /**
     * @return array{terminal: Terminal, token: string}
     *
     * @throws ValidationException
     */
    public function handle(string $code, string $deviceName): array
    {
        return DB::transaction(function () use ($code, $deviceName): array {
            $terminal = Terminal::query()
                ->where('pairing_code_hash', GeneratePairingCode::hash($code))
                ->where('pairing_code_expires_at', '>', now())
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($terminal === null) {
                throw ValidationException::withMessages([
                    'code' => 'That code is not right or has expired. Make a new one in Admin → Terminals.',
                ]);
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
    }
}
