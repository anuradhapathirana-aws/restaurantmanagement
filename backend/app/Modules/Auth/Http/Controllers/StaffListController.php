<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Licensing\Modules;
use App\Core\Terminals\CurrentTerminal;
use App\Models\User;
use App\Modules\Auth\Http\Resources\StaffMemberResource;
use App\Modules\Auth\StaffDirectory;
use App\Modules\Billing\Shifts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/auth/staff: the sign-in screen (spec §1). Staff tiles in the prototype's
 * order (by role, then name), who is on shift, and the status list's lines.
 */
final class StaffListController
{
    public function __invoke(Request $request, StaffDirectory $directory, Shifts $shifts): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);

        $openShifts = $shifts->openAtOutlet($terminal->outlet_id)->keyBy('opened_by');

        $order = array_flip(['cashier', 'waiter', 'reception', 'manager']);
        $staff = $directory->forTerminal($terminal)->with('roles')->get()
            ->sortBy([
                fn (User $a, User $b): int => ($order[$a->posRole()] ?? 9) <=> ($order[$b->posRole()] ?? 9),
                fn (User $a, User $b): int => strcmp($a->name, $b->name),
            ])
            ->values()
            ->map(fn (User $user): array => [
                ...(new StaffMemberResource($user))->toArray($request),
                'on_shift_since' => $openShifts->get($user->getKey())?->opened_at?->toIso8601String(),
            ]);

        $terminalShift = $shifts->openOn($terminal);

        return response()->json(['data' => [
            'staff' => $staff,
            'terminal_shift' => $terminalShift === null ? null : [
                'opened_at' => $terminalShift->opened_at->toIso8601String(),
                'opened_by' => $terminalShift->openedBy->shortName(),
            ],
            // Open orders come with F13 (decision D9).
            'open_orders' => 0,
            'tables_in_use' => $this->tablesInUse($terminal->outlet_id),
        ]]);
    }

    /** "3 tables in use" (F6): the outlet's tables with an order on them. Core reads the table, not the optional module. */
    private function tablesInUse(string $outletId): int
    {
        if (! Modules::enabled('Tables')) {
            return 0;
        }

        return DB::table('dining_tables')->where('outlet_id', $outletId)->whereNull('deleted_at')
            ->where('is_active', true)->where('status', '!=', 'free')->count();
    }
}
