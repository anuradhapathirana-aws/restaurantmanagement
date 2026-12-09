<?php

namespace App\Modules\Billing\Support;

use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Enums\ShiftReportKind;
use App\Modules\Billing\Models\Shift;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;

/**
 * The X / Z report paper (spec §11, prototype paperReport): every figure it prints, frozen into
 * shift_reports.data, so the screen, the printer and a later reprint all read the same numbers.
 *
 * - X: "X REPORT, MID-SHIFT", "Printed", numbered with the Z number this shift will get (D4).
 * - Z: "Z REPORT, END OF SHIFT", "Closed", its own Z number, the count, the difference and
 *   "Closed with approval of Ruwan".
 * - The front desk prints "Receptionist" and ROOM ADVANCES (taken, by method) in place of
 *   "Cashier" and TABLE ADVANCES (taken, used, refunded, kept).
 *
 * @phpstan-import-type Summary from ShiftSummary
 *
 * @phpstan-type Paper array{
 *     kind: 'X'|'Z', title: string, number: string,
 *     business: array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool},
 *     terminal: string, staff_label: string, staff: string, opened: string, time_label: string, time: string,
 *     summary: Summary, cash_rounding: bool, counted: string|null, difference: string|null, approved_by: string|null,
 * }
 */
final class ShiftReportPaper
{
    public function __construct(
        private readonly ShiftSummary $summary,
        private readonly SettingsRepository $settings,
        private readonly TakeNumber $numbers,
    ) {}

    /** @return Paper */
    public function for(Shift $shift, ShiftReportKind $kind, CarbonInterface $at, ?string $zNumber = null, ?string $counted = null, ?User $approvedBy = null): array
    {
        $shift->loadMissing('terminal', 'openedBy');
        $s = $this->settings->for($shift->terminal);
        $summary = $this->summary->for($shift);
        $time = fn (CarbonInterface $t): string => $t->copy()->timezone((string) config('app.timezone'))->format($s->string('locale.time_format') === '12h' ? 'g:i A' : 'H:i');
        $desk = $summary['drawer'] === 'front_desk';

        $number = $kind === ShiftReportKind::Z
            ? (string) $zNumber
            : (string) preg_replace('/^Z/', 'X', $this->numbers->peek(DocumentType::ZReport));

        return [
            'kind' => $kind->value,
            'title' => $kind === ShiftReportKind::Z ? 'Z REPORT, END OF SHIFT' : 'X REPORT, MID-SHIFT',
            'number' => $number,
            'business' => BillPaper::business($s),
            'terminal' => $shift->terminal->code,
            'staff_label' => $desk ? 'Receptionist' : 'Cashier',
            'staff' => $shift->openedBy->shortName(),
            'opened' => $time($shift->opened_at),
            'time_label' => $kind === ShiftReportKind::Z ? 'Closed' : 'Printed',
            'time' => $time($at),
            'summary' => $summary,
            // "Rounding total, only when cash rounding is on and the total is not zero."
            'cash_rounding' => $s->bool('money.cash_rounding.enabled') && ! BigDecimal::of($summary['rounding'])->isZero(),
            'counted' => $counted,
            'difference' => $counted === null ? null : (string) BigDecimal::of($counted)->minus($summary['expected'])->toScale(2),
            'approved_by' => $approvedBy?->shortName(),
        ];
    }
}
