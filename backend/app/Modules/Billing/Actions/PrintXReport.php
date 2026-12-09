<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ShiftReportKind;
use App\Modules\Billing\Events\ShiftReportPrinted;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Billing\Shifts;
use App\Modules\Billing\Support\ShiftReportPaper;
use Illuminate\Validation\ValidationException;

/**
 * Print X report (spec §11): a reading of the shift so far; the shift stays open. The figures are
 * frozen in shift_reports, and the slip prints on the terminal's receipt printer after the commit.
 */
final class PrintXReport
{
    public function __construct(private readonly Shifts $shifts, private readonly ShiftReportPaper $paper) {}

    /** @throws ValidationException */
    public function handle(Terminal $terminal, User $by): ShiftReport
    {
        $shift = $this->shifts->openOn($terminal)
            ?? throw ValidationException::withMessages(['shift' => TakePayment::NO_SHIFT]);

        $now = now();
        $report = ShiftReport::query()->create([
            'shift_id' => $shift->getKey(),
            'kind' => ShiftReportKind::X,
            'data' => $this->paper->for($shift, ShiftReportKind::X, $now),
            'printed_by' => $by->getKey(),
            'printed_at' => $now,
        ]);

        activity('shifts')->performedOn($shift)->causedBy($by)->event('x-report')
            ->withProperties(['terminal' => $terminal->code])
            ->log("X report printed on {$terminal->code}");

        ShiftReportPrinted::dispatch($report->getKey(), $terminal->getKey(), $by->getKey());

        return $report;
    }
}
