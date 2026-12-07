<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\Actions\EndStaffSession;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffSessionEnd;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:sanctum + terminal: the X-Staff-Session header ("{id}|{secret}") must name an
 * open session of this terminal, for an active person, younger than
 * pos.auth.session_max_hours. Every POS write uses ['auth:sanctum', 'terminal', 'staff', 'idempotent'].
 */
final class AuthenticateStaff
{
    public const HEADER = 'X-Staff-Session';

    public const SIGNED_OUT = 'staff_session';

    public function __construct(private readonly EndStaffSession $endSession) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $this->find($request);

        if ($session === null) {
            return $this->signedOut();
        }

        if ($session->hasExpired()) {
            $this->endSession->handle($session, StaffSessionEnd::Expired);

            return $this->signedOut();
        }

        if ($session->last_used_at === null || $session->last_used_at->lt(now()->subMinute())) {
            $session->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->attributes->set(CurrentStaff::ATTRIBUTE, $session);

        return $next($request);
    }

    /** The `code` lets the POS tell this 401 (lock the screen) from a bad device token (unpaired). */
    private function signedOut(): Response
    {
        return response()->json(['message' => 'Sign in again.', 'code' => self::SIGNED_OUT], 401);
    }

    private function find(Request $request): ?StaffSession
    {
        $terminal = CurrentTerminal::from($request);
        [$id, $secret] = array_pad(explode('|', (string) $request->header(self::HEADER), 2), 2, '');

        if ($terminal === null || $id === '' || $secret === '') {
            return null;
        }

        $session = StaffSession::query()->open()
            ->whereKey($id)
            ->where('terminal_id', $terminal->getKey())
            ->with('user')
            ->first();

        if ($session === null || ! hash_equals($session->token_hash, hash('sha256', $secret))) {
            return null;
        }

        return $session->user !== null && $session->user->is_active ? $session : null;
    }
}
