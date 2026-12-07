<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Actions\EndStaffSession;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Auth\StaffSessionEnd;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** POST /api/auth/lock: the rail avatar (Lock). The POS never waits for this answer. */
final class LockController
{
    public function __invoke(Request $request, EndStaffSession $endSession): Response
    {
        $endSession->handle(CurrentStaff::session($request), StaffSessionEnd::Lock);

        return response()->noContent();
    }
}
