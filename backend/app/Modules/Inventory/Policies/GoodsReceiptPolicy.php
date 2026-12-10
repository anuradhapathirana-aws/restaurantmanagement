<?php

namespace App\Modules\Inventory\Policies;

/** Goods received (GRN). */
final class GoodsReceiptPolicy extends StockDocumentPolicy
{
    public static function permission(): string
    {
        return 'inventory.receive';
    }
}
