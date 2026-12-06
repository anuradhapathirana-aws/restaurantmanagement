<?php

namespace App\Core\Terminals\Actions;

use App\Core\Models\Terminal;

/** Revoke a terminal's old device tokens and give it a new one. Shown once, never stored in plain text. */
final class IssueDeviceToken
{
    public static function for(Terminal $terminal, string $deviceName): string
    {
        $terminal->tokens()->delete();

        return $terminal->createToken(mb_substr("device: {$deviceName}", 0, 255), ['terminal'])->plainTextToken;
    }
}
