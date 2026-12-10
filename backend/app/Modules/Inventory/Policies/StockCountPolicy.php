<?php

namespace App\Modules\Inventory\Policies;

/** Stock counts: inventory.count starts and fills them in; posting needs inventory.count_post too. */
final class StockCountPolicy extends StockDocumentPolicy
{
    public static function permission(): string
    {
        return 'inventory.count';
    }
}
