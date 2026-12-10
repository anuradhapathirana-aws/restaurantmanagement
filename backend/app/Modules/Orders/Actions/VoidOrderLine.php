<?php

namespace App\Modules\Orders\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Kitchen\Actions\CreateVoidTickets;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Events\OrderLinesVoided;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Support\OpenOrders;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/orders/{order}/lines/{line}/void (spec §9, prototype lineVoid): a sent item comes off
 * the bill with a manager's approval. The line is voided, never deleted; a VOID ticket goes to its
 * station ("KOT-0040 printed at the kitchen."); the totals are worked out again; the void is
 * logged with the reason and the approver. An unsent line is simply removed by the next Send.
 */
final class VoidOrderLine
{
    public const NOT_SENT = 'This item was not sent. Remove it instead.';

    public function __construct(
        private readonly Approvals $approvals,
        private readonly CreateVoidTickets $tickets,
        private readonly RecalculateOrder $recalculate,
    ) {}

    /**
     * @return array{order: Order, tickets: Collection<int, KitchenTicket>, approved_by: string}
     *
     * @throws ValidationException
     */
    public function handle(Order $order, string $lineId, ?string $approvalId, Terminal $terminal, User $by): array
    {
        return DB::transaction(function () use ($order, $lineId, $approvalId, $terminal, $by): array {
            $locked = OpenOrders::lock($order, $terminal);
            SplitLock::assertOpen($locked->getKey(), SplitLock::VOID_LINE);
            $line = OrderLine::query()->where('order_id', $locked->getKey())->whereKey($lineId)->lockForUpdate()->first();
            if ($line === null || $line->status === LineStatus::Voided) {
                throw ValidationException::withMessages(['line' => 'This item is no longer on the order. Refresh and try again.']);
            }
            if ($line->status !== LineStatus::Sent) {
                throw ValidationException::withMessages(['line' => self::NOT_SENT]);
            }

            $approval = $this->approvals->check($approvalId, ApprovalAction::VoidLine, 'order_line', $line->getKey(), $terminal);
            $amount = $line->line_total;

            $line->forceFill(['status' => LineStatus::Voided, 'voided_at' => now(), 'void_approval_id' => $approval->getKey()])->save();
            $tickets = $this->tickets->handle($locked, new Collection([$line]), $terminal, $by, $approval->reason_text);
            $this->recalculate->handle($locked);

            activity('orders')->performedOn($line)->causedBy($by)->event('line_voided')
                ->withProperties([
                    'order_id' => $locked->getKey(),
                    'order' => $locked->number,
                    'item' => $line->item_name,
                    'quantity' => $line->quantity,
                    'amount' => $amount,
                    'reason' => $approval->reason_text,
                    'approved_by' => $approval->approvedBy->shortName(),
                    'tickets' => $tickets->pluck('number')->all(),
                    'terminal' => $terminal->code,
                ])
                ->log("{$line->item_name} voided on order {$locked->number}");
            OrderLinesVoided::dispatch($locked->getKey(), [(string) $line->getKey()]);
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['order' => $locked, 'tickets' => $tickets, 'approved_by' => $approval->approvedBy->shortName()];
        });
    }
}
