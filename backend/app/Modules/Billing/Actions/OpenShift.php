<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ShiftStatus;
use App\Modules\Billing\Models\Shift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Open a shift on this terminal's cash drawer with the counted opening float (spec §1,
 * step 3). One open shift per terminal, checked under a lock on the terminal row.
 */
final class OpenShift
{
    /** @throws ValidationException */
    public function handle(Terminal $terminal, User $by, string $openingFloat): Shift
    {
        return DB::transaction(function () use ($terminal, $by, $openingFloat): Shift {
            $locked = Terminal::query()->whereKey($terminal->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->has_cash_drawer) {
                throw ValidationException::withMessages(['opening_float' => 'This terminal has no cash drawer.']);
            }

            if (Shift::query()->open()->where('terminal_id', $locked->getKey())->exists()) {
                throw ValidationException::withMessages(['opening_float' => 'A shift is already open on this terminal.']);
            }

            $shift = Shift::query()->create([
                'outlet_id' => $locked->outlet_id,
                'terminal_id' => $locked->getKey(),
                'status' => ShiftStatus::Open,
                'opened_by' => $by->getKey(),
                'opened_at' => now(),
                'opening_float' => $openingFloat,
            ]);
            $shift->setRelation('openedBy', $by);

            activity('shifts')->performedOn($shift)->causedBy($by)->event('opened')
                ->withProperties(['terminal' => $locked->code, 'opening_float' => $shift->opening_float])
                ->log("Shift opened on {$locked->code}");

            return $shift;
        });
    }
}
