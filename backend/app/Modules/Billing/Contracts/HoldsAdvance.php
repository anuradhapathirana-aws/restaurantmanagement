<?php

namespace App\Modules\Billing\Contracts;

use App\Core\Settings\ResolvedSettings;

/**
 * A record an advance is taken for (advances.advanceable): a table reservation (F8), later a room
 * booking (F12). Billing prints the advance receipt from these rows without knowing the module
 * behind them.
 */
interface HoldsAdvance
{
    /**
     * The rows under the receipt number: [["Reservation", "RS-0012"], ["Guest", "Perera"], …].
     *
     * @return list<array{0: string, 1: string}>
     */
    public function advanceReceiptRows(): array;

    /** The line under the amount: "The advance is deducted from your final bill. Cancel at least 24 hours before for a full refund." */
    public function advanceReceiptNote(ResolvedSettings $settings): string;
}
