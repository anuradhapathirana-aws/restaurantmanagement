<?php

namespace App\Modules\Inventory\Listeners;

use App\Modules\Inventory\Jobs\DeductStockForOrderLines;
use App\Modules\Inventory\Jobs\ReturnStockForVoidedLines;
use App\Modules\Orders\Events\OrderLinesSent;
use App\Modules\Orders\Events\OrderLinesVoided;

/**
 * Hears Send and voids after they commit (registered only while Inventory is on) and queues the
 * stock work, so the POS request does nothing more than push a job.
 */
final class QueueStockForOrderLines
{
    public function sent(OrderLinesSent $event): void
    {
        DeductStockForOrderLines::dispatch($event->lineIds);
    }

    public function voided(OrderLinesVoided $event): void
    {
        ReturnStockForVoidedLines::dispatch($event->lineIds);
    }
}
