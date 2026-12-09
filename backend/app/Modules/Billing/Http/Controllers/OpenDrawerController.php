<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\OpenCashDrawer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/drawer/open (spec §11, the Drawer key): drawer.open; logs a no-sale. */
final class OpenDrawerController
{
    public function __invoke(Request $request, OpenCashDrawer $open): JsonResponse
    {
        $staff = CurrentStaff::user($request);
        abort_unless($staff->can('drawer.open'), 403);
        $event = $open->handle(CurrentTerminal::of($request), $staff);

        return response()->json(['data' => ['id' => $event->getKey(), 'kind' => $event->kind->value]], 201);
    }
}
