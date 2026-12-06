<?php

namespace App\Core\Terminals\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Terminals → Unpair: the device's token stops working at once (a lost or
 * replaced device). Pair a device again to connect a new one.
 */
final class UnpairTerminal
{
    public function handle(Terminal $terminal, User $by): void
    {
        DB::transaction(function () use ($terminal, $by): void {
            $terminal->tokens()->delete();
            $terminal->forceFill([
                'paired_at' => null,
                'pairing_code_hash' => null,
                'pairing_code_expires_at' => null,
            ])->save();

            activity('terminals')->performedOn($terminal)->causedBy($by)->event('unpaired')
                ->log("{$terminal->code} unpaired");
        });
    }
}
