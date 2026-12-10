<?php

namespace App\Modules\Inventory\Jobs;

use App\Modules\Inventory\Actions\TakeStockForSales;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Takes the stock of lines just sent (inventory-plan §6), on its own `inventory` queue so it never
 * delays printing, and never inside the Send: the POS never waits for stock. Safe to retry.
 */
final class DeductStockForOrderLines implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> seconds between tries (a lock wait on a busy item) */
    public array $backoff = [5, 15, 60, 300];

    /** @param list<string> $lineIds */
    public function __construct(public readonly array $lineIds)
    {
        $this->onQueue('inventory');
    }

    public function handle(TakeStockForSales $take): void
    {
        $take->handle($this->lineIds);
    }
}
