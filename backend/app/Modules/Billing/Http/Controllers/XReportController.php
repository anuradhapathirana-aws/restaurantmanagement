<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\PrintXReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/cashup/x-report (spec §11, Print X report): the X paper. The shift stays open. */
final class XReportController
{
    public function __invoke(Request $request, PrintXReport $print): JsonResponse
    {
        $staff = CurrentStaff::user($request);
        abort_unless($staff->can('cashup.close'), 403);
        $report = $print->handle(CurrentTerminal::of($request), $staff);

        return response()->json(['data' => ['paper' => $report->data]]);
    }
}
