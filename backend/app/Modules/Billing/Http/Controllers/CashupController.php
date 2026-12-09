<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Http\Resources\ShiftResource;
use App\Modules\Billing\Shifts;
use App\Modules\Billing\Support\ShiftSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/cashup (spec §11): this terminal's open shift and its summary, or no shift ("No shift
 * is open"). The drawer is the terminal's (front desk on a desk terminal, D2).
 */
final class CashupController
{
    public function __invoke(Request $request, Shifts $shifts, ShiftSummary $summary): JsonResponse
    {
        abort_unless(CurrentStaff::user($request)->can('cashup.close'), 403);
        $shift = $shifts->openOn(CurrentTerminal::of($request));

        return response()->json(['data' => [
            'shift' => $shift === null ? null : ShiftResource::make($shift)->toArray($request),
            'summary' => $shift === null ? null : $summary->for($shift),
        ]]);
    }
}
