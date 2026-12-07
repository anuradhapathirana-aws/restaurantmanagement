<?php

namespace App\Modules\Auth\Actions;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffDirectory;
use App\Modules\Auth\StaffSessionEnd;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/auth/pin (spec §1): the person tapped their tile and typed their PIN.
 * - Wrong PINs count per person: after security.pin_max_attempts within
 *   security.pin_lockout_minutes, that person is locked out for the rest of the window
 *   (decision D3). Other staff can still sign in.
 * - A right PIN ends any other session on this terminal (one person at a time) and
 *   starts a new one. The secret is returned once; only its hash is kept.
 */
final class SignInWithPin
{
    public const WRONG_PIN = 'That PIN is not right. Try again.';

    public function __construct(
        private readonly StaffDirectory $directory,
        private readonly SettingsRepository $settings,
        private readonly EndStaffSession $endSession,
    ) {}

    /**
     * @return array{session: StaffSession, token: string}
     *
     * @throws ValidationException
     */
    public function handle(Terminal $terminal, string $userId, string $pin): array
    {
        $user = $this->directory->forTerminal($terminal)->whereKey($userId)->first();
        if ($user === null) {
            throw ValidationException::withMessages(['pin' => self::WRONG_PIN]);
        }

        $settings = $this->settings->for($terminal);
        $maxAttempts = $settings->int('security.pin_max_attempts');
        $lockoutSeconds = $settings->int('security.pin_lockout_minutes') * 60;
        $key = 'pin-sign-in:'.$user->getKey();

        // Count the try before checking it: tries sent at the same moment can't all slip
        // past the limit while bcrypt runs. A right PIN clears the count again.
        $attempt = RateLimiter::hit($key, $lockoutSeconds);
        if ($attempt > $maxAttempts) {
            throw $this->lockedOut($key);
        }

        if (! Hash::check($pin, (string) $user->getRawOriginal('pin'))) {
            $locked = $attempt >= $maxAttempts;

            activity('auth')->performedOn($user)->event($locked ? 'pin-locked-out' : 'pin-wrong')
                ->withProperties(['terminal' => $terminal->code])
                ->log($locked ? 'Locked out after too many wrong PINs' : 'Wrong PIN');

            throw $locked ? $this->lockedOut($key) : ValidationException::withMessages(['pin' => self::WRONG_PIN]);
        }

        RateLimiter::clear($key);

        return $this->startSession($terminal, $user);
    }

    /** @return array{session: StaffSession, token: string} */
    private function startSession(Terminal $terminal, User $user): array
    {
        $secret = Str::random(48);

        $session = DB::transaction(function () use ($terminal, $user, $secret): StaffSession {
            // Two sign-ins on one terminal at once: the second waits, then replaces the first.
            Terminal::query()->whereKey($terminal->getKey())->lockForUpdate()->first();

            StaffSession::query()->open()->where('terminal_id', $terminal->getKey())->with('user')->get()
                ->each(fn (StaffSession $previous) => $this->endSession->handle($previous, StaffSessionEnd::Replaced));

            $session = StaffSession::query()->create([
                'terminal_id' => $terminal->getKey(),
                'user_id' => $user->getKey(),
                'token_hash' => hash('sha256', $secret),
                'started_at' => now(),
                'last_used_at' => now(),
            ]);

            activity('auth')->performedOn($session)->causedBy($user)->event('signed-in')
                ->withProperties(['terminal' => $terminal->code])
                ->log("Signed in on {$terminal->code}");

            return $session;
        });
        $session->setRelation('user', $user);

        return ['session' => $session, 'token' => $session->getKey().'|'.$secret];
    }

    private function lockedOut(string $key): ValidationException
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        return ValidationException::withMessages([
            'pin' => 'Too many wrong PINs. Try again in '.$minutes.' '.Str::plural('minute', $minutes).', or ask a manager.',
        ])->status(423);
    }
}
