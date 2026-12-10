<?php

namespace App\Modules\Inventory\Console;

use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Inventory\Support\StockReports;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Nightly check (inventory-plan §8): every cached stock level must equal the sum of its movements.
 * A difference means something wrote to stock_levels outside StockLedger; it is logged, not
 * repaired, so someone looks at why. Fails (exit 1) when it finds one.
 */
final class CheckStockLevelsCommand extends Command
{
    protected $signature = 'inventory:check-levels';

    protected $description = 'Compare each stock level with the stock ledger and log any difference';

    public function handle(): int
    {
        $differences = StockReports::levelDifferences();
        if ($differences->isEmpty()) {
            $this->info('Every stock level matches the ledger.');

            return self::SUCCESS;
        }

        $items = StockItem::withTrashed()->whereKey($differences->pluck('stock_item_id')->unique()->all())->pluck('code', 'id');
        $locations = StockLocation::withTrashed()->whereKey($differences->pluck('stock_location_id')->unique()->all())->pluck('code', 'id');

        $rows = $differences->map(fn (object $row): array => [
            $items->get($row->stock_item_id, $row->stock_item_id),
            $locations->get($row->stock_location_id, $row->stock_location_id),
            StockLedger::trim((string) $row->on_hand),
            StockLedger::trim((string) $row->ledger),
        ]);

        foreach ($differences as $i => $row) {
            Log::error('Stock level differs from the stock ledger.', [
                'stock_item_id' => $row->stock_item_id,
                'item' => $rows[$i][0],
                'stock_location_id' => $row->stock_location_id,
                'location' => $rows[$i][1],
                'level' => $rows[$i][2],
                'ledger' => $rows[$i][3],
            ]);
        }

        $this->error("{$differences->count()} stock level(s) differ from the ledger:");
        $this->table(['Item', 'Location', 'Level', 'Ledger'], $rows->all());

        return self::FAILURE;
    }
}
