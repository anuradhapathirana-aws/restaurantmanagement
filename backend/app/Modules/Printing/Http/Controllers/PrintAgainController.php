<?php

namespace App\Modules\Printing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Printing\Actions\PrintAgain;
use App\Modules\Printing\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/print-jobs/{job}/retry: Print again on the POS's print-failed alert (F5 D6). */
final class PrintAgainController
{
    public function __invoke(Request $request, PrintJob $job, PrintAgain $printAgain): JsonResponse
    {
        abort_unless(CurrentStaff::user($request)->can('orders.bill'), 403);
        abort_unless($job->printer->outlet_id === CurrentTerminal::of($request)->outlet_id, 404);

        $printAgain->handle($job);

        return response()->json(['data' => ['id' => $job->getKey(), 'status' => $job->status->value]]);
    }
}
