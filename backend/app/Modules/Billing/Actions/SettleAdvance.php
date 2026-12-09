<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Approval;
use LogicException;

/**
 * Settles a held advance once, inside the caller's transaction (spec §8, architecture-plan §3.2):
 *
 * - used: the bill it was on is paid; any part bigger than the bill is returned to the guest;
 * - kept: a no-show, or a cancellation that keeps it as a fee;
 * - refunded: a cancellation a manager approved, paid back by the method it was taken by.
 *
 * The shift is the one that settles it, so cash-up (F11) shows the advances used, kept and
 * refunded, and a cash refund leaves that drawer.
 */
final class SettleAdvance
{
    public function handle(Advance $advance, AdvanceStatus $to, ?string $shiftId, ?User $by, ?Approval $approval = null, string $returned = '0.00'): Advance
    {
        if ($advance->status !== AdvanceStatus::Held || $to === AdvanceStatus::Held) {
            throw new LogicException("Advance {$advance->number} is already {$advance->status->value}.");
        }

        $now = now();
        $advance->forceFill([
            'status' => $to,
            'settled_shift_id' => $shiftId,
            'settled_by' => $by?->getKey(),
            'refund_approval_id' => $approval?->getKey(),
            'settled_at' => $now,
            'used_at' => $to === AdvanceStatus::Used ? $now : null,
            'returned_amount' => $returned,
        ])->save();

        activity('billing')->performedOn($advance)->causedBy($by)->event('advance_'.$to->value)
            ->withProperties(['advance' => $advance->number, 'amount' => $advance->amount, 'returned' => $returned, 'approved_by' => $approval?->approved_by])
            ->log("Advance {$advance->number} {$to->value}");

        return $advance;
    }
}
