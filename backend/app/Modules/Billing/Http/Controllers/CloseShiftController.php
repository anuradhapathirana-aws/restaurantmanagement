<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\CloseShift;
use App\Modules\Billing\Http\Requests\CloseShiftRequest;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/cashup/close (spec §11, Close shift). Idempotent: a retry gets the first Z report.
 * The staff session ends with it, so the POS goes back to sign-in with "Shift closed".
 */
final class CloseShiftController
{
    public function __invoke(CloseShiftRequest $request, CloseShift $close): JsonResponse
    {
        /** @var list<array{denomination: string, quantity: int}> $counts */
        $counts = array_values($request->validated('counts'));
        $report = $close->handle(CurrentTerminal::of($request), CurrentStaff::user($request), $counts, $request->validated('approval_id'));

        return response()->json(['data' => ['number' => $report->number, 'paper' => $report->data]]);
    }
}
