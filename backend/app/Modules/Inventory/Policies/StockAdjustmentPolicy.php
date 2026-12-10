<?php

namespace App\Modules\Inventory\Policies;

/** Adjustments, opening stock included. */
final class StockAdjustmentPolicy extends StockDocumentPolicy
{
    public static function permission(): string
    {
        return 'inventory.adjust';
    }
}
