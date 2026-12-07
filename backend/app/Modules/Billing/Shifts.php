<?php

namespace App\Modules\Billing;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Models\Shift;
use Illuminate\Database\Eloquent\Collection;

/** Shift questions the sign-in screen asks (spec §1). */
final class Shifts
{
    /** @return Collection<int, Shift> the outlet's open shifts (who is on shift, spec §1). */
    public function openAtOutlet(string $outletId): Collection
    {
        return Shift::query()->open()->where('outlet_id', $outletId)->get(['id', 'opened_by', 'opened_at']);
    }

    public function openOn(Terminal $terminal): ?Shift
    {
        return Shift::query()->open()->where('terminal_id', $terminal->getKey())->with('openedBy')->latest('opened_at')->first();
    }

    /**
     * Step 3 (Open a shift) shows when the terminal has a cash drawer, the person may use
     * it, and no shift is open on it. A shift someone else opened counts (decision D5):
     * the shift belongs to the drawer, not to the person.
     */
    public function needsShift(Terminal $terminal, User $user): bool
    {
        return $terminal->has_cash_drawer
            && $user->can('drawer.open')
            && ! Shift::query()->open()->where('terminal_id', $terminal->getKey())->exists();
    }
}
