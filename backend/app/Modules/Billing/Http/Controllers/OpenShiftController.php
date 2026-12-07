<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\OpenShift;
use App\Modules\Billing\Http\Requests\OpenShiftRequest;
use App\Modules\Billing\Http\Resources\ShiftResource;
use Illuminate\Http\JsonResponse;

final class OpenShiftController
{
    public function __invoke(OpenShiftRequest $request, OpenShift $openShift): JsonResponse
    {
        $shift = $openShift->handle(
            CurrentTerminal::of($request),
            CurrentStaff::user($request),
            (string) $request->validated('opening_float'),
        );

        return (new ShiftResource($shift))->response()->setStatusCode(201);
    }
}
