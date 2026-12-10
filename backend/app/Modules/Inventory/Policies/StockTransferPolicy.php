<?php

namespace App\Modules\Inventory\Policies;

/** Transfers (receiving one needs inventory.transfer_receive). */
final class StockTransferPolicy extends StockDocumentPolicy
{
    public static function permission(): string
    {
        return 'inventory.transfer';
    }
}
