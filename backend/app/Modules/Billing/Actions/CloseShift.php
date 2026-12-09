<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Auth\Actions\EndStaffSession;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffSessionEnd;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Enums\ShiftReportKind;
use App\Modules\Billing\Enums\ShiftStatus;
use App\Modules\Billing\Events\ShiftReportPrinted;
use App\Modules\Billing\Models\Shift;
use App\Modules\Billing\Models\ShiftCashCount;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Billing\Support\ShiftReportPaper;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Close shift (spec §11): needs a count above 0 and a manager's approval (close_shift, reasons End
 * of day / Shift change / Drawer swap). Under a lock on the shift it stores the note-by-note count,
 * expected, counted and the difference, takes the Z number, freezes the Z report, closes the shift
 * and signs everyone out of this terminal (D7). The Z slip prints after the commit.
 */
final class CloseShift
{
    public const NOT_COUNTED = 'Count the drawer first';

    public function __construct(
        private readonly Approvals $approvals,
        private readonly ShiftReportPaper $paper,
        private readonly TakeNumber $numbers,
        private readonly SettingsRepository $settings,
        private readonly EndStaffSession $endSession,
    ) {}

    /**
     * @param  list<array{denomination: string|int|float, quantity: int}>  $counts
     *
     * @throws ValidationException
     */
    public function handle(Terminal $terminal, User $by, array $counts, ?string $approvalId): ShiftReport
    {
        $rows = $this->rows($terminal, $counts);

        $report = DB::transaction(function () use ($terminal, $by, $rows, $approvalId): ShiftReport {
            $shift = Shift::query()->open()->where('terminal_id', $terminal->getKey())->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['shift' => TakePayment::NO_SHIFT]);

            $approval = $this->approvals->check($approvalId, ApprovalAction::CloseShift, 'shift', $shift->getKey(), $terminal);

            $counted = array_reduce($rows, fn (BigDecimal $a, array $r): BigDecimal => $a->plus($r['amount']), BigDecimal::zero());
            $now = now();
            $number = $this->numbers->handle(DocumentType::ZReport);
            $paper = $this->paper->for($shift, ShiftReportKind::Z, $now, $number, (string) $counted->toScale(2), $approval->approvedBy);

            foreach ($rows as $row) {
                ShiftCashCount::query()->create(['shift_id' => $shift->getKey(), ...$row]);
            }

            $shift->forceFill([
                'status' => ShiftStatus::Closed,
                'closed_by' => $by->getKey(),
                'closed_at' => $now,
                'close_approval_id' => $approval->getKey(),
                'expected_cash' => $paper['summary']['expected'],
                'counted_cash' => $paper['counted'],
                'difference' => $paper['difference'],
            ])->save();

            $report = ShiftReport::query()->create([
                'shift_id' => $shift->getKey(),
                'kind' => ShiftReportKind::Z,
                'number' => $number,
                'data' => $paper,
                'printed_by' => $by->getKey(),
                'printed_at' => $now,
            ]);

            StaffSession::query()->open()->where('terminal_id', $terminal->getKey())->with('user')->get()
                ->each(fn (StaffSession $session) => $this->endSession->handle($session, StaffSessionEnd::ShiftClosed, $by));

            activity('shifts')->performedOn($shift)->causedBy($by)->event('closed')
                ->withProperties([
                    'terminal' => $terminal->code,
                    'z_report' => $number,
                    'expected' => $paper['summary']['expected'],
                    'counted' => $paper['counted'],
                    'difference' => $paper['difference'],
                    'approved_by' => $approval->approved_by,
                    'reason' => $approval->reason_text,
                ])
                ->log("Shift closed on {$terminal->code}, {$number}");

            return $report;
        });

        ShiftReportPrinted::dispatch($report->getKey(), $terminal->getKey(), $by->getKey());

        return $report;
    }

    /**
     * The count, one row per denomination with notes or coins in it. Only the outlet's
     * denominations (cashup.denominations); the total must be above 0.
     *
     * @param  list<array{denomination: string|int|float, quantity: int}>  $counts
     * @return list<array{denomination: string, quantity: int, amount: string}>
     *
     * @throws ValidationException
     */
    private function rows(Terminal $terminal, array $counts): array
    {
        $allowed = array_map(fn (mixed $d): string => (string) BigDecimal::of((string) $d)->toScale(2), $this->settings->for($terminal)->list('cashup.denominations'));

        $rows = [];
        foreach ($counts as $count) {
            $denomination = (string) BigDecimal::of((string) $count['denomination'])->toScale(2);
            if (! in_array($denomination, $allowed, true)) {
                throw ValidationException::withMessages(['counts' => "There is no note or coin of {$denomination}."]);
            }
            if ($count['quantity'] <= 0) {
                continue;
            }
            $quantity = ($rows[$denomination]['quantity'] ?? 0) + $count['quantity'];
            $rows[$denomination] = [
                'denomination' => $denomination,
                'quantity' => $quantity,
                'amount' => (string) BigDecimal::of($denomination)->multipliedBy($quantity)->toScale(2),
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['counts' => self::NOT_COUNTED.'.']);
        }

        return array_values($rows);
    }
}
