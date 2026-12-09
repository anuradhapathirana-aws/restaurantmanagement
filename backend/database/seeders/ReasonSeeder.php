<?php

namespace Database\Seeders;

use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Models\Reason;
use Illuminate\Database\Seeder;

/**
 * The prototype's reason chips (spec §9): DISC_REASONS, the line void reasons and VOID_REASONS;
 * spec §8: the reasons for refunding a reservation's advance.
 * Seeded on every installation; the client edits them in Admin → Reasons. A dialog that already
 * has reasons (switched-off ones count) is left alone, so a rerun never adds them twice.
 */
class ReasonSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const CHIPS = [
        'discount' => ['Regular guest', 'Service complaint', 'Staff meal', 'Manager offer'],
        'void_line' => ['Customer changed mind', 'Wrong item entered', 'Out of stock'],
        'void_order' => ['Customer left', 'Entered by mistake', 'Kitchen could not make it'],
        'reservation_cancel' => ['Cancelled in time', 'Hotel cancelled', 'Goodwill'],
        'close_shift' => ['End of day', 'Shift change', 'Drawer swap'],
    ];

    public function run(): void
    {
        foreach (self::CHIPS as $context => $labels) {
            if (Reason::withTrashed()->where('context', $context)->exists()) {
                continue;
            }
            foreach ($labels as $sort => $label) {
                Reason::query()->create(['context' => ReasonContext::from($context), 'label' => $label, 'sort' => $sort + 1]);
            }
        }
    }
}
