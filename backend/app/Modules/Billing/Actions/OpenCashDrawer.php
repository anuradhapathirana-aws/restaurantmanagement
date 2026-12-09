<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\DrawerEvent;
use App\Modules\Billing\Events\CashDrawerOpened;
use App\Modules\Billing\Models\CashDrawerEvent;
use App\Modules\Billing\Shifts;
use Illuminate\Validation\ValidationException;

/**
 * The Drawer key (spec §11): opens the cash drawer outside a payment and logs a no-sale against
 * the till's open shift: "Cash drawer opened. No-sale logged for Nimali."
 */
final class OpenCashDrawer
{
    public const NO_DRAWER = 'This terminal has no cash drawer.';

    public function __construct(private readonly Shifts $shifts) {}

    /** @throws ValidationException */
    public function handle(Terminal $terminal, User $by): CashDrawerEvent
    {
        if (! $terminal->has_cash_drawer) {
            throw ValidationException::withMessages(['drawer' => self::NO_DRAWER]);
        }
        $shift = $this->shifts->openOn($terminal)
            ?? throw ValidationException::withMessages(['drawer' => TakePayment::NO_SHIFT]);

        $event = CashDrawerEvent::query()->create([
            'shift_id' => $shift->getKey(),
            'terminal_id' => $terminal->getKey(),
            'user_id' => $by->getKey(),
            'kind' => DrawerEvent::NoSale,
        ]);

        activity('shifts')->performedOn($shift)->causedBy($by)->event('no-sale')
            ->withProperties(['terminal' => $terminal->code])
            ->log("Cash drawer opened on {$terminal->code} (no-sale)");

        CashDrawerOpened::dispatch($event->getKey(), $terminal->getKey(), $by->getKey());

        return $event;
    }
}
