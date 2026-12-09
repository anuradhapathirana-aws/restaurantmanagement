<?php

namespace App\Modules\Billing\Support;

use App\Core\Settings\SettingsRepository;
use App\Modules\Billing\Contracts\HoldsAdvance;
use App\Modules\Billing\Models\Advance;
use LogicException;

/**
 * The advance receipt slip (spec §8, prototype paperAdvance), for the screen and the printer:
 * ADVANCE RECEIPT, ADV-000231, the booking's rows (reservation, guest, phone, date, time, guests,
 * table), ADVANCE LKR, Paid by, the refund note and "Taken by Nimali, 16:40".
 */
final class AdvancePaper
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @return array{number: string, business: array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool},
     *               rows: list<array{0: string, 1: string}>, amount: string, method: string, note: string, taken: string}
     */
    public function for(Advance $advance): array
    {
        $advance->loadMissing('advanceable', 'method', 'takenBy', 'terminal');
        $for = $advance->advanceable;
        if (! $for instanceof HoldsAdvance) {
            throw new LogicException("Advance {$advance->number} has no booking.");
        }

        $s = $this->settings->for($advance->terminal);
        $at = $advance->created_at->timezone((string) config('app.timezone'));

        return [
            'number' => $advance->number,
            'business' => BillPaper::business($s),
            'rows' => $for->advanceReceiptRows(),
            'amount' => $advance->amount,
            'method' => $advance->method->name,
            'note' => $for->advanceReceiptNote($s),
            'taken' => 'Taken by '.$advance->takenBy->shortName().', '.$at->format($s->string('locale.time_format') === '12h' ? 'g:i A' : 'H:i'),
        ];
    }
}
