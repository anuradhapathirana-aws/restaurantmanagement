<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Actions\SettleAdvance;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Shifts;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancel booking (spec §8, prototype res-cancel-do): Keep advance (a cancellation fee), or Refund,
 * which needs a manager's approval with a reason (Cancelled in time / Hotel cancelled / Goodwill).
 * A refund is paid back by the method it was taken by, out of this till's shift; cash opens the
 * drawer. The tables are free again.
 */
final class CancelReservation
{
    public const NO_SHIFT = 'This till has no open shift. Sign in again to open one.';

    public function __construct(
        private readonly SettleAdvance $settle,
        private readonly Shifts $shifts,
        private readonly Approvals $approvals,
    ) {}

    /**
     * @return array{reservation: TableReservation, advance: Advance|null, approval: Approval|null}
     *
     * @throws ValidationException
     */
    public function handle(TableReservation $reservation, Terminal $terminal, User $by, bool $refund, ?string $approvalId): array
    {
        return DB::transaction(function () use ($reservation, $terminal, $by, $refund, $approvalId): array {
            $locked = Reservations::lockBooked($reservation, $terminal->outlet_id);
            $advance = Advance::query()->whereMorphedTo('advanceable', $locked)->where('status', AdvanceStatus::Held)->lockForUpdate()->first();
            $shift = $this->shifts->openOn($terminal);
            $approval = null;

            if ($advance !== null && $refund) {
                $approval = $this->approvals->check($approvalId, ApprovalAction::RefundAdvance, 'advance', $advance->getKey(), $terminal);
                if ($shift === null) {
                    throw ValidationException::withMessages(['reservation' => self::NO_SHIFT]);
                }
                $this->settle->handle($advance->loadMissing('method'), AdvanceStatus::Refunded, $shift->getKey(), $by, $approval);
                AdvancePrintRequested::dispatch($advance->getKey(), $terminal->getKey(), $by->getKey(), false, $advance->method->opens_drawer);
            } elseif ($advance !== null) {
                $this->settle->handle($advance, AdvanceStatus::Kept, $shift?->getKey(), $by);
            }

            Reservations::release($locked);
            $locked->forceFill([
                'status' => ReservationStatus::Cancelled,
                'closed_by' => $by->getKey(),
                'closed_at' => now(),
                'close_reason_id' => $approval?->reason_id,
            ])->save();

            activity('tables')->performedOn($locked)->causedBy($by)->event('reservation_cancelled')
                ->withProperties([
                    'reservation' => $locked->number,
                    'advance' => $advance?->number,
                    'refunded' => $approval?->amount,
                    'kept' => $approval === null ? $advance?->amount : null,
                    'approved_by' => $approval?->approved_by,
                    'reason' => $approval?->reason_text,
                    'terminal' => $terminal->code,
                ])
                ->log($approval !== null ? "Reservation {$locked->number} cancelled, advance refunded" : "Reservation {$locked->number} cancelled, advance kept");
            ReservationsChanged::dispatch($terminal->outlet_id);

            return ['reservation' => $locked, 'advance' => $advance, 'approval' => $approval?->loadMissing('approvedBy')];
        });
    }
}
