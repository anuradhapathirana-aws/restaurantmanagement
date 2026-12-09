<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\GrantApproval;
use App\Modules\Billing\Http\Requests\GrantApprovalRequest;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/approvals: the approval's id, which the discount or void then carries, and the
 * approver's name for the toast ("Void approved by Ruwan.").
 */
final class ApprovalController
{
    public function __invoke(GrantApprovalRequest $request, GrantApproval $grant): JsonResponse
    {
        /** @var array{action: string, order_id?: string|null, advance_id?: string|null, line_id?: string|null, reason_id: string, pin?: string|null, discount?: array{type: string, value: string|int|float}|null, amount?: string|int|float|null} $data */
        $data = $request->validated();
        $approval = $grant->handle(CurrentTerminal::of($request), CurrentStaff::user($request), $data);

        return response()->json(['data' => [
            'id' => $approval->getKey(),
            'reason' => $approval->reason_text,
            'approved_by' => ['id' => $approval->approved_by, 'name' => $approval->approvedBy->shortName()],
        ]], 201);
    }
}
