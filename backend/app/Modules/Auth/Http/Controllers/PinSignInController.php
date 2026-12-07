<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\Actions\SignInWithPin;
use App\Modules\Auth\Http\Requests\PinSignInRequest;
use App\Modules\Auth\Http\Resources\StaffMemberResource;
use App\Modules\Billing\Http\Resources\ShiftResource;
use App\Modules\Billing\Shifts;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/auth/pin. Answers the session secret (sent back as X-Staff-Session), who
 * signed in with their permissions, and whether step 3 (Open a shift) comes next.
 */
final class PinSignInController
{
    public function __invoke(PinSignInRequest $request, SignInWithPin $signIn, Shifts $shifts): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);
        ['session' => $session, 'token' => $token] = $signIn->handle(
            $terminal,
            (string) $request->validated('user_id'),
            (string) $request->validated('pin'),
        );

        $user = $session->user->load('roles');
        $shift = $shifts->openOn($terminal);

        return response()->json(['data' => [
            'session' => $token,
            'user' => [
                ...(new StaffMemberResource($user))->toArray($request),
                'permissions' => $user->getAllPermissions()->pluck('name')->sort()->values(),
            ],
            'needs_shift' => $shifts->needsShift($terminal, $user),
            'shift' => $shift === null ? null : (new ShiftResource($shift))->toArray($request),
        ]], 201);
    }
}
