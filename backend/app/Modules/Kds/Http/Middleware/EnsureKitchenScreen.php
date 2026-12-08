<?php

namespace App\Modules\Kds\Http\Middleware;

use App\Core\Enums\TerminalKind;
use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Auth\Http\Middleware\AuthenticateStaff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:sanctum + terminal (F5 D3): a kitchen or bar screen paired as a KDS terminal needs
 * no staff PIN; on any other terminal the screen is the rail's Kitchen, for signed-in staff
 * with pos.use.
 */
final class EnsureKitchenScreen
{
    public function __construct(private readonly AuthenticateStaff $staff) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (CurrentTerminal::of($request)->kind === TerminalKind::Kds) {
            return $next($request);
        }

        return $this->staff->handle($request, function (Request $request) use ($next): Response {
            abort_unless(CurrentStaff::user($request)->can('pos.use'), 403);

            return $next($request);
        });
    }
}
