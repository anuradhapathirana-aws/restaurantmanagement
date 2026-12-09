<?php

namespace App\Modules\Billing\Support;

use App\Core\Enums\TerminalKind;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\Shift;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Every figure of the cash-up screen and the X / Z paper (spec §11, prototype shiftSummary),
 * read from the database for one shift. Money is added with BigDecimal and returned as strings.
 *
 * - Sales are the shift's completed payments (the amount applied to the bill: net of change,
 *   with cash rounding), by method and by group: cash, cards, bank + cheque + voucher, rooms.
 * - Advances are money held for guests, never sales (architecture-plan §3.2): taken on this
 *   shift (shift_id); used, refunded or kept on this shift (settled_shift_id). What an advance
 *   paid back when it was bigger than the bill (returned_amount, F8 D5) counts as refunded.
 * - Expected in drawer = opening float + cash sales + cash advances taken − cash advances paid
 *   back (database-plan §5.2).
 * - Discounts: on the orders this shift finished paying. Voids: the voids approved on this shift
 *   and carried out. Open orders: the outlet's open and bill-printed orders with items (D5).
 * - The drawer is the terminal's: a desk terminal is the front desk drawer (D2).
 *
 * @phpstan-type Row array{code: string, name: string, amount: string}
 * @phpstan-type Summary array{
 *     drawer: 'restaurant'|'front_desk',
 *     receipts: int,
 *     sales: array{by_method: list<Row>, cash: string, cards: string, other: string, rooms: string, total: string},
 *     advances: array{count: int, taken: string, by_method: list<Row>, used: string, refunded: string, kept: string, cash_net: string},
 *     opening_float: string,
 *     expected: string,
 *     discounts: string,
 *     voids: array{count: int, amount: string},
 *     open_orders: array{count: int, total: string},
 *     rounding: string,
 * }
 */
final class ShiftSummary
{
    /** @return Summary */
    public function for(Shift $shift): array
    {
        $shift->loadMissing('terminal');
        $methods = PaymentMethod::withTrashed()->orderBy('sort')->orderBy('name')->get()->keyBy('id');

        $sales = $this->sales($shift, $methods);
        $advances = $this->advances($shift, $methods);

        $expected = BigDecimal::of($shift->opening_float)->plus($sales['cash'])->plus($advances['cash_net']);

        return [
            'drawer' => $shift->terminal->kind === TerminalKind::Desk ? 'front_desk' : 'restaurant',
            'receipts' => Receipt::query()->where('shift_id', $shift->getKey())->count(),
            'sales' => $sales,
            'advances' => $advances,
            'opening_float' => $this->money($shift->opening_float),
            'expected' => $this->money($expected),
            'discounts' => $this->discounts($shift),
            'voids' => $this->voids($shift),
            'open_orders' => $this->openOrders($shift),
            'rounding' => $this->rounding($shift),
        ];
    }

    /**
     * @param  Collection<string, PaymentMethod>  $methods
     * @return array{by_method: list<Row>, cash: string, cards: string, other: string, rooms: string, total: string}
     */
    private function sales(Shift $shift, Collection $methods): array
    {
        /** @var array<string, string> $byId */
        $byId = Payment::query()->where('shift_id', $shift->getKey())->where('status', PaymentStatus::Completed)
            ->groupBy('payment_method_id')->selectRaw('payment_method_id, SUM(amount) as total')
            ->pluck('total', 'payment_method_id')->all();

        $groups = ['cash' => BigDecimal::zero(), 'cards' => BigDecimal::zero(), 'other' => BigDecimal::zero(), 'rooms' => BigDecimal::zero()];
        $rows = [];
        foreach ($methods as $id => $method) {
            if (! isset($byId[$id])) {
                continue;
            }
            $amount = BigDecimal::of((string) $byId[$id]);
            $group = match ($method->kind) {
                PaymentMethodKind::Cash => 'cash',
                PaymentMethodKind::Card => 'cards',
                PaymentMethodKind::RoomCharge => 'rooms',
                default => 'other',
            };
            $groups[$group] = $groups[$group]->plus($amount);
            $rows[] = ['code' => $method->code, 'name' => $method->name, 'amount' => $this->money($amount)];
        }

        $total = array_reduce($groups, fn (BigDecimal $a, BigDecimal $b): BigDecimal => $a->plus($b), BigDecimal::zero());

        return ['by_method' => $rows, ...array_map(fn (BigDecimal $v): string => $this->money($v), $groups), 'total' => $this->money($total)];
    }

    /**
     * @param  Collection<string, PaymentMethod>  $methods
     * @return array{count: int, taken: string, by_method: list<Row>, used: string, refunded: string, kept: string, cash_net: string}
     */
    private function advances(Shift $shift, Collection $methods): array
    {
        $isCash = fn (Advance $a): bool => $methods->get($a->payment_method_id)?->kind === PaymentMethodKind::Cash;
        $sum = fn (iterable $amounts): BigDecimal => array_reduce([...$amounts], fn (BigDecimal $a, string $v): BigDecimal => $a->plus($v), BigDecimal::zero());

        $taken = Advance::query()->where('shift_id', $shift->getKey())->get(['id', 'amount', 'payment_method_id']);
        $settled = Advance::query()->where('settled_shift_id', $shift->getKey())->get(['id', 'amount', 'returned_amount', 'payment_method_id', 'status']);

        $used = $settled->where('status', AdvanceStatus::Used);
        $refunded = $settled->where('status', AdvanceStatus::Refunded);

        // Paid back: a refunded advance in full, and what a used advance returned over the bill.
        $paidBack = fn (bool $cashOnly): BigDecimal => $sum($refunded->filter(fn (Advance $a): bool => ! $cashOnly || $isCash($a))->pluck('amount'))
            ->plus($sum($used->filter(fn (Advance $a): bool => ! $cashOnly || $isCash($a))->pluck('returned_amount')));

        $cashIn = $sum($taken->filter($isCash)->pluck('amount'));

        $byMethod = [];
        foreach ($methods->filter(fn (PaymentMethod $m): bool => $m->is_active && ! $m->trashed() && in_array($m->kind, [PaymentMethodKind::Cash, PaymentMethodKind::Card, PaymentMethodKind::Bank], true)) as $id => $method) {
            $byMethod[] = ['code' => $method->code, 'name' => $method->name, 'amount' => $this->money($sum($taken->where('payment_method_id', $id)->pluck('amount')))];
        }

        return [
            'count' => $taken->count(),
            'taken' => $this->money($sum($taken->pluck('amount'))),
            'by_method' => $byMethod,
            'used' => $this->money($sum($used->pluck('amount'))->minus($sum($used->pluck('returned_amount')))),
            'refunded' => $this->money($paidBack(false)),
            'kept' => $this->money($sum($settled->where('status', AdvanceStatus::Kept)->pluck('amount'))),
            'cash_net' => $this->money($cashIn->minus($paidBack(true))),
        ];
    }

    /** Orders whose last receipt is on this shift: the shift that finished paying them. */
    private function paidHere(Shift $shift): Builder
    {
        $last = Receipt::query()->selectRaw('MAX(issued_at)')->whereColumn('receipts.order_id', 'orders.id');

        return Order::query()->where('status', OrderStatus::Paid)
            ->whereIn('id', Receipt::query()->select('order_id')->where('shift_id', $shift->getKey())->whereNotNull('order_id'))
            ->whereNotExists(fn ($q) => $q->from('receipts as later')->whereColumn('later.order_id', 'orders.id')
                ->where('later.shift_id', '!=', $shift->getKey())
                ->where('later.issued_at', '>=', $last));
    }

    private function discounts(Shift $shift): string
    {
        $row = $this->paidHere($shift)->selectRaw('COALESCE(SUM(line_discount_total), 0) as on_lines, COALESCE(SUM(discount_amount), 0) as on_orders')->toBase()->first();

        return $this->money(BigDecimal::of((string) ($row->on_lines ?? 0))->plus((string) ($row->on_orders ?? 0)));
    }

    /** @return array{count: int, amount: string} */
    private function voids(Shift $shift): array
    {
        $done = Approval::query()->where('shift_id', $shift->getKey())
            ->where(fn ($q) => $q
                ->where(fn ($l) => $l->where('action', ApprovalAction::VoidLine)
                    ->whereIn('id', OrderLine::query()->select('void_approval_id')->whereNotNull('void_approval_id')))
                ->orWhere(fn ($o) => $o->where('action', ApprovalAction::VoidOrder)
                    ->whereIn('id', Order::query()->select('void_approval_id')->whereNotNull('void_approval_id'))))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->toBase()->first();

        return ['count' => (int) ($done->n ?? 0), 'amount' => $this->money((string) ($done->total ?? 0))];
    }

    /** @return array{count: int, total: string} */
    private function openOrders(Shift $shift): array
    {
        $row = Order::query()->where('outlet_id', $shift->outlet_id)
            ->whereIn('status', [OrderStatus::Open, OrderStatus::BillPrinted])
            ->whereExists(fn ($q) => $q->from('order_lines')->whereColumn('order_lines.order_id', 'orders.id')->where('order_lines.status', '!=', LineStatus::Voided->value))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as total')->toBase()->first();

        return ['count' => (int) ($row->n ?? 0), 'total' => $this->money((string) ($row->total ?? 0))];
    }

    /** Cash rounding: on the cash payments (cash_only) and in the orders' totals (all). */
    private function rounding(Shift $shift): string
    {
        $payments = (string) Payment::query()->where('shift_id', $shift->getKey())->where('status', PaymentStatus::Completed)->sum('rounding_amount');
        $orders = (string) $this->paidHere($shift)->sum('rounding_amount');

        return $this->money(BigDecimal::of($payments)->plus($orders));
    }

    private function money(BigDecimal|string $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2);
    }
}
