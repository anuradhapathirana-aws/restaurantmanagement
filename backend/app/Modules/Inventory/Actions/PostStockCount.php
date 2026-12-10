<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\StockApprovals;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a reviewed count (inventory-plan §5): one `count_variance` movement per line with a
 * difference, at the average cost. The difference was frozen at the snapshot, so what was sold
 * since stays counted: the level becomes counted + what moved after the snapshot. A count is a
 * fact, so posting never checks stock.
 *
 * Whose differences add up (without signs) to more than inventory.count_approval_threshold needs
 * a manager (F14 D1): the person posting holds inventory.approve, or a manager's PIN and a reason
 * come with it.
 */
final class PostStockCount
{
    private const THRESHOLD = 'inventory.count_approval_threshold';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly StockApprovals $approvals,
    ) {}

    /** @throws ValidationException */
    public function handle(StockCount $count, User $by, ?string $pin = null, ?string $approvalReason = null): StockCount
    {
        $approver = $this->approvals->approver($by, $pin);

        return DB::transaction(function () use ($count, $by, $approver, $approvalReason): StockCount {
            $count = StockCount::query()->lockForUpdate()->findOrFail($count->getKey());
            if ($count->status !== CountStatus::Review) {
                throw ValidationException::withMessages(['lines' => "{$count->number} is {$count->status->getLabel()}, so it can't be posted."]);
            }

            $lines = $count->lines()->get();
            $approval = $this->approvals->record($count, ApprovalAction::StockCount, self::value($count), self::THRESHOLD, $by, $approver, $approvalReason);

            $this->ledger->post($lines
                ->filter(fn (StockCountLine $line): bool => ! BigDecimal::of($line->variance_qty ?? '0')->isZero())
                ->map(fn (StockCountLine $line): StockEntry => new StockEntry(
                    $line->stock_item_id, $count->stock_location_id, StockMovementType::CountVariance, (string) $line->variance_qty, $line,
                ))->values()->all(), $by, neverBlock: true);

            $count->forceFill([
                'status' => CountStatus::Posted,
                'posted_by' => $by->getKey(),
                'posted_at' => now(),
                'approval_id' => $approval?->getKey(),
            ])->save();
            Audit::document($count, $by, 'posted', "Stock count {$count->number} posted");

            return $count;
        });
    }

    /** True when posting this count needs a manager's PIN from $by (the Post pop-up then asks for it). */
    public function needsApproval(StockCount $count, User $by): bool
    {
        return $this->approvals->needed(self::value($count), self::THRESHOLD, $by);
    }

    /** The differences' value added up without signs: a shortage of 6,000 and a surplus of 6,000 are 12,000 to explain. */
    public static function value(StockCount $count): BigDecimal
    {
        return BigDecimal::of((string) ($count->lines()->selectRaw('COALESCE(SUM(ABS(variance_cost)), 0) AS total')->value('total') ?? '0'))->toScale(2);
    }
}
