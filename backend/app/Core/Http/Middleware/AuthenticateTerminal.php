<?php

namespace App\Core\Http\Middleware;

use App\Core\Terminals\CurrentTerminal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:sanctum: the token must belong to an active terminal.
 * Records when the terminal was last seen (at most once a minute, to keep requests fast).
 */
final class AuthenticateTerminal
{
    public function handle(Request $request, Closure $next): Response
    {
        $terminal = CurrentTerminal::from($request);

        if ($terminal === null || ! $terminal->is_active) {
            return response()->json(['message' => 'This terminal is not connected. Pair it again in Admin → Terminals.'], 401);
        }

        $every = (int) config('pos.terminals.last_seen_every_seconds');
        if ($terminal->last_seen_at === null || $terminal->last_seen_at->lt(now()->subSeconds($every))) {
            $terminal->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
