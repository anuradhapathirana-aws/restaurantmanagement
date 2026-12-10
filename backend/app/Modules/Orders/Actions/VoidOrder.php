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
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Events\OrderLinesVoided;
use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OpenOrders;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/orders/{order}/void (spec §9, prototype void-do): the whole order, with a manager's
 * approval. Sent items get a VOID ticket per station; every line is voided (never deleted); the
 * order is voided and keeps its totals, so cash-up can add up what was voided; its tables are
 * freed (OrderVoided, heard by Tables). Logged with the reason and the approver.
 */
final class VoidOrder
{
    public function __construct(
        private readonly Approvals $approvals,
        private readonly CreateVoidTickets $tickets,
    ) {}

    /**
     * @return array{order: Order, tickets: Collection<int, KitchenTicket>, approved_by: string}
     *
     * @throws ValidationException
     */
    public function handle(Order $order, ?string $approvalId, Terminal $terminal, User $by): array
    {
        return DB::transaction(function () use ($order, $approvalId, $terminal, $by): array {
            $locked = OpenOrders::lock($order, $terminal);
            SplitLock::assertOpen($locked->getKey(), SplitLock::VOID_ORDER);
            $approval = $this->approvals->check($approvalId, ApprovalAction::VoidOrder, 'order', $locked->getKey(), $terminal);

            $lines = $locked->lines()->where('status', '!=', LineStatus::Voided)->lockForUpdate()->get();
            $sent = $lines->filter(fn ($l): bool => $l->status === LineStatus::Sent)->values();
            $tickets = $this->tickets->handle($locked, $sent, $terminal, $by, $approval->reason_text);

            $now = now();
            $locked->lines()->whereKey($lines->modelKeys())
                ->update(['status' => LineStatus::Voided, 'voided_at' => $now, 'void_approval_id' => $approval->getKey(), 'updated_at' => $now]);
            $locked->forceFill(['status' => OrderStatus::Voided, 'voided_at' => $now, 'void_approval_id' => $approval->getKey()])->save();
            OrderVoided::dispatch($locked);
            if ($sent->isNotEmpty()) {
                OrderLinesVoided::dispatch($locked->getKey(), $sent->map(fn ($l): string => (string) $l->getKey())->all());
            }

            activity('orders')->performedOn($locked)->causedBy($by)->event('order_voided')
                ->withProperties([
                    'order' => $locked->number,
                    'total' => $locked->total,
                    'lines' => $lines->count(),
                    'reason' => $approval->reason_text,
                    'approved_by' => $approval->approvedBy->shortName(),
                    'tickets' => $tickets->pluck('number')->all(),
                    'terminal' => $terminal->code,
                ])
                ->log("Order {$locked->number} voided");
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['order' => $locked, 'tickets' => $tickets, 'approved_by' => $approval->approvedBy->shortName()];
        });
    }
}
