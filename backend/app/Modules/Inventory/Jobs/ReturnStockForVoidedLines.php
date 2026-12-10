<?php

namespace App\Modules\Inventory\Jobs;

use App\Modules\Inventory\Actions\ReturnStockForVoids;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Gives back the stock of voided sent lines (inventory-plan §6), on the `inventory` queue. Safe to retry. */
final class ReturnStockForVoidedLines implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> seconds between tries */
    public array $backoff = [5, 15, 60, 300];

    /** @param list<string> $lineIds */
    public function __construct(public readonly array $lineIds)
    {
        $this->onQueue('inventory');
    }

    public function handle(ReturnStockForVoids $return): void
    {
        $return->handle($this->lineIds);
    }
}
