<?php

namespace App\Core\Console\Commands;

use App\Core\Models\Terminal;
use App\Core\Terminals\Actions\IssueDeviceToken;
use Illuminate\Console\Command;

/**
 * Development and IT-company tool until the "Connect this terminal" screen exists:
 * prints a new device token for a terminal and revokes its old ones.
 */
final class IssueTerminalTokenCommand extends Command
{
    protected $signature = 'pos:terminal:token {code : The terminal code, e.g. POS-01}';

    protected $description = 'Make a new device token for a terminal (revokes its old tokens)';

    public function handle(): int
    {
        $terminal = Terminal::query()->where('code', $this->argument('code'))->first();
        if ($terminal === null) {
            $this->error("No terminal has the code {$this->argument('code')}.");

            return self::FAILURE;
        }

        $token = IssueDeviceToken::for($terminal, 'artisan');
        $terminal->forceFill(['paired_at' => now()])->save();

        // Like pairing from the device: Admin → Activity shows when a token was made, and how.
        activity('terminals')->performedOn($terminal)->event('paired')
            ->withProperties(['device' => 'artisan', 'via' => 'pos:terminal:token'])
            ->log("{$terminal->code} paired from the command line");

        $this->info("Device token for {$terminal->code}. It is shown once; store it in the terminal:");
        $this->line($token);

        return self::SUCCESS;
    }
}
