<?php

namespace App\Modules\Billing\Support;

use App\Core\Models\Terminal;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Models\Approval;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Checks the approval a discount, void, advance refund (F8) or shift close (F11) carries (F9 D1). An approval is one
 * manager decision: this action, on this order, line or advance, for this value, from this terminal. Using it again for
 * the same thing (a retried Send, an outbox replay) is the same decision, so it is accepted.
 */
final class Approvals
{
    public const MISSING = 'This needs a manager\'s approval. Ask a manager again.';

    /**
     * @param  'order'|'order_line'|'advance'|'shift'  $subjectType
     * @param  array{type: string, value: string}|null  $discount  the discount it must have approved
     *
     * @throws ValidationException
     */
    public function check(?string $approvalId, ApprovalAction $action, string $subjectType, string $subjectId, Terminal $terminal, ?array $discount = null): Approval
    {
        $approval = $approvalId === null ? null : Approval::query()->with('approvedBy')->find($approvalId);

        $matches = $approval !== null
            && $approval->action === $action
            && $approval->approvable_type === $subjectType
            && $approval->approvable_id === $subjectId
            && $approval->terminal_id === $terminal->getKey()
            && ($discount === null || $this->sameDiscount($approval->details, $discount));

        if (! $matches) {
            throw ValidationException::withMessages(['approval_id' => self::MISSING]);
        }

        return $approval;
    }

    /**
     * @param  array<string, mixed>|null  $details
     * @param  array{type: string, value: string}  $discount
     */
    private function sameDiscount(?array $details, array $discount): bool
    {
        return ($details['type'] ?? null) === $discount['type']
            && is_numeric($details['value'] ?? null)
            && BigDecimal::of((string) $details['value'])->isEqualTo($discount['value']);
    }
}
