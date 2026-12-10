<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Voided sent lines give their stock back (inventory-plan §6), run by ReturnStockForVoidedLines
 * after the void. A bought-in item always comes back (the bottle is unopened): one
 * `sale_reversal` per sale movement of the line, at the same location, at the average cost.
 * Dishes follow the void reason's stock action from F15; until then only bought-in items track
 * stock.
 *
 * The sale is taken first, so a void whose deduction has not run yet still balances. Safe to run
 * again: the ledger never writes the same (line, item, sale_reversal) twice.
 */
final class ReturnStockForVoids
{
    public function __construct(
        private readonly TakeStockForSales $take,
        private readonly StockLedger $ledger,
    ) {}

    /** @param list<string> $lineIds */
    public function handle(array $lineIds): void
    {
        if ($lineIds === []) {
            return;
        }

        DB::transaction(function () use ($lineIds): void {
            $this->take->handle($lineIds);

            $lines = OrderLine::query()->whereKey($lineIds)->where('status', LineStatus::Voided)->get()->keyBy('id');
            $retail = MenuItem::withTrashed()->whereKey($lines->pluck('menu_item_id')->unique()->all())
                ->where('kind', MenuItemKind::Retail)->pluck('id')->all();
            $lines = $lines->filter(fn (OrderLine $line): bool => in_array($line->menu_item_id, $retail, true));
            if ($lines->isEmpty()) {
                return;
            }

            $sales = StockMovement::query()
                ->where('source_type', (new OrderLine)->getMorphClass())->whereIn('source_id', $lines->keys()->all())
                ->where('type', StockMovementType::Sale)
                ->get();

            $entries = $sales->map(fn (StockMovement $sale): StockEntry => new StockEntry(
                $sale->stock_item_id,
                $sale->stock_location_id,
                StockMovementType::SaleReversal,
                (string) BigDecimal::of($sale->quantity)->negated(),
                $lines[$sale->source_id],
                occurredAt: $lines[$sale->source_id]->voided_at,
            ))->values()->all();

            $this->ledger->post($entries, null, neverBlock: true);
        });
    }
}
