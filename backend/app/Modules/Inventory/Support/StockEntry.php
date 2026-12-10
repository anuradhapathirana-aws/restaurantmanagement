<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Enums\StockMovementType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One change to post to the ledger: a signed quantity in the item's base unit. With a unit cost,
 * stock coming in changes the item's weighted average cost; without one, it moves at the current
 * average (transfers, sales, waste, counts).
 */
final readonly class StockEntry
{
    public function __construct(
        public string $stockItemId,
        public string $stockLocationId,
        public StockMovementType $type,
        public string $quantity,
        public Model $source,
        public ?string $unitCost = null,
        public ?string $departmentId = null,
        public ?CarbonInterface $occurredAt = null,
    ) {}
}
