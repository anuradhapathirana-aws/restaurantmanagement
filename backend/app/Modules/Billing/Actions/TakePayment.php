<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Enums\BillSplitMode;
use App\Modules\Billing\Enums\BillSplitStatus;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Events\ReceiptIssued;
use App\Modules\Billing\Models\BillSplit;
use App\Modules\Billing\Models\BillSplitPart;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Shifts;
use App\Modules\Billing\Support\SplitCalculator;
use App\Modules\Billing\Support\Tenders;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Support\OpenOrders;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/orders/{order}/payments (spec §10, prototype pay-done). One transaction:
 *
 * 1. The order is locked; it must be open or bill printed, with nothing left unsent.
 * 2. What is due: the whole bill (its balance), or one part of a split bill. A split is saved
 *    with its first part's payment, the parts worked out here again, and locked (F10 D3).
 * 3. The POS sends the amount it showed; when the server's differs, nothing is taken.
 * 4. The tenders (Tenders): only cash over, change, cash rounding.
 * 5. The receipt (B01-001087, the terminal's own sequence) and one payment row per tender,
 *    against the till's open shift.
 * 6. Once everything is paid the order is paid and its tables are freed (OrderPaid).
 *
 * The receipt prints and the drawer opens after the commit (ReceiptIssued).
 */
final class TakePayment
{
    public const UNSENT = 'Send the new items before taking payment.';

    public const CHANGED = 'The bill changed. Check the amount and try again.';

    public const NO_SHIFT = 'This till has no open shift. Sign in again to open one.';

    public const NO_METHOD = 'This payment method can\'t be used here.';

    /** No tenders while something is left to pay (none are needed when an advance covers the bill). */
    public const NO_TENDERS = 'Choose how the guest pays.';

    public function __construct(
        private readonly RecalculateOrder $recalculate,
        private readonly SplitCalculator $splits,
        private readonly Tenders $tenders,
        private readonly TakeNumber $numbers,
        private readonly Shifts $shifts,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * @param  array{amount_due?: string|int|float|null, part?: int|null,
     *               split?: array{mode: string, guests: int, assign?: array<string, int>}|null,
     *               tenders: list<array{method: string, amount: string|int|float, reference?: string|null}>}  $data  validated (TakePaymentRequest)
     * @return array{order: Order, receipt: Receipt, split: BillSplit|null}
     *
     * @throws ValidationException
     */
    public function handle(Order $order, Terminal $terminal, User $by, array $data): array
    {
        $methods = PaymentMethod::query()->whereIn('code', array_column($data['tenders'], 'method'))->get()->keyBy('code');
        $tenders = [];
        foreach ($data['tenders'] as $i => $t) {
            $method = $methods->get($t['method']);
            if ($method === null || ! $method->is_active || $method->kind === PaymentMethodKind::RoomCharge) {
                throw ValidationException::withMessages(["tenders.{$i}.method" => self::NO_METHOD]);
            }
            $reference = trim((string) ($t['reference'] ?? ''));
            $tenders[] = ['method' => $method, 'amount' => (string) BigDecimal::of((string) $t['amount'])->toScale(2, RoundingMode::HalfUp), 'reference' => $reference === '' ? null : $reference];
        }

        return DB::transaction(function () use ($order, $terminal, $by, $data, $tenders): array {
            $locked = OpenOrders::lock($order, $terminal);
            if ($locked->lines()->where('status', LineStatus::Pending)->exists()) {
                throw ValidationException::withMessages(['order' => self::UNSENT]);
            }
            $shift = $this->shifts->openOn($terminal) ?? throw ValidationException::withMessages(['order' => self::NO_SHIFT]);

            $this->recalculate->handle($locked);
            [$split, $part] = $this->partToPay($locked, $by, $data);
            $due = $part !== null ? $part->total : $locked->balance_due;

            if (isset($data['amount_due']) && ! BigDecimal::of((string) $data['amount_due'])->isEqualTo($due)) {
                throw ValidationException::withMessages(['amount_due' => self::CHANGED]);
            }

            if ($tenders === [] && BigDecimal::of($due)->isPositive()) {
                throw ValidationException::withMessages(['tenders' => self::NO_TENDERS]);
            }

            $settled = $this->tenders->settle($due, $tenders, $this->settings->for($terminal));
            $now = now();

            $receipt = Receipt::query()->create([
                'outlet_id' => $locked->outlet_id,
                'number' => $this->numbers->handle(DocumentType::Receipt, $terminal),
                'order_id' => $locked->getKey(),
                'bill_split_part_id' => $part?->getKey(),
                'terminal_id' => $terminal->getKey(),
                'shift_id' => $shift->getKey(),
                'total' => $settled['settled'],
                'change_given' => $settled['change'],
                'issued_by' => $by->getKey(),
                'issued_at' => $now,
            ]);
            foreach ($settled['rows'] as $row) {
                Payment::query()->create([
                    'outlet_id' => $locked->outlet_id,
                    'order_id' => $locked->getKey(),
                    'bill_split_part_id' => $part?->getKey(),
                    'receipt_id' => $receipt->getKey(),
                    'shift_id' => $shift->getKey(),
                    'terminal_id' => $terminal->getKey(),
                    'payment_method_id' => $row['method']->getKey(),
                    'amount' => $row['amount'],
                    'tendered' => $row['tendered'],
                    'change_given' => $row['change'],
                    'rounding_amount' => $row['rounding'],
                    'reference' => $row['reference'],
                    'status' => PaymentStatus::Completed,
                    'received_by' => $by->getKey(),
                ]);
            }

            $part?->forceFill(['paid_at' => $now])->save();
            $allPaid = $split === null || ! $split->splitParts()->whereNull('paid_at')->exists();
            if ($allPaid) {
                $locked->forceFill(['status' => OrderStatus::Paid, 'paid_at' => $now])->save();
                OrderPaid::dispatch($locked);
            }

            activity('billing')->performedOn($locked)->causedBy($by)->event($allPaid ? 'paid' : 'part_paid')
                ->withProperties([
                    'order' => $locked->number,
                    'receipt' => $receipt->number,
                    'part' => $part?->label(),
                    'amount' => $settled['settled'],
                    'change' => $settled['change'],
                    'tenders' => array_map(fn (array $r): array => ['method' => $r['method']->code, 'amount' => $r['amount']], $settled['rows']),
                    'terminal' => $terminal->code,
                ])
                ->log($part === null ? "Order {$locked->number} paid, receipt {$receipt->number}" : "{$part->label()} of order {$locked->number} paid, receipt {$receipt->number}");

            $opensDrawer = collect($settled['rows'])->contains(fn (array $r): bool => $r['method']->opens_drawer);
            ReceiptIssued::dispatch($receipt->getKey(), $by->getKey(), $opensDrawer);
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['order' => $locked->refresh(), 'receipt' => $receipt, 'split' => $split?->refresh()];
        });
    }

    /**
     * The split part this payment is for, saving the split with its first part's payment.
     *
     * @param  array{part?: int|null, split?: array{mode: string, guests: int, assign?: array<string, int>}|null}  $data
     * @return array{0: BillSplit|null, 1: BillSplitPart|null}
     *
     * @throws ValidationException
     */
    private function partToPay(Order $order, User $by, array $data): array
    {
        $split = BillSplit::query()->where('order_id', $order->getKey())->where('status', BillSplitStatus::Locked)->lockForUpdate()->first();
        $partNo = $data['part'] ?? null;

        if ($split === null && empty($data['split'])) {
            if ($partNo !== null) {
                throw ValidationException::withMessages(['part' => self::CHANGED]);
            }

            return [null, null];
        }
        if ($partNo === null) {
            throw ValidationException::withMessages(['part' => 'This bill is split. Take each payment from the cart.']);
        }

        $split ??= $this->saveSplit($order, $by, $data['split'] ?? []);
        $part = $split->splitParts()->where('part_no', $partNo)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['part' => self::CHANGED]);
        if ($part->paid_at !== null) {
            throw ValidationException::withMessages(['part' => "{$part->label()} is already paid."]);
        }

        return [$split, $part];
    }

    /**
     * @param  array{mode?: string, guests?: int, assign?: array<string, int>}  $input
     *
     * @throws ValidationException
     */
    private function saveSplit(Order $order, User $by, array $input): BillSplit
    {
        $mode = BillSplitMode::from((string) ($input['mode'] ?? 'equal'));
        $guests = (int) ($input['guests'] ?? 0);
        $lines = $order->lines()->where('status', '!=', LineStatus::Voided)->get();

        $parts = $this->splits->parts($mode, $guests, [
            'subtotal' => $order->subtotal,
            'discount' => (string) BigDecimal::of($order->line_discount_total)->plus($order->discount_amount),
            'service' => $order->service_amount,
            'tax' => $order->tax_amount,
            'due' => $order->balance_due,
        ], $lines->map(fn (OrderLine $l): array => ['id' => $l->getKey(), 'amount' => $this->lineAmount($l)])->values()->all(), $input['assign'] ?? []);

        $split = BillSplit::query()->create([
            'order_id' => $order->getKey(),
            'mode' => $mode,
            'parts' => $guests,
            'status' => BillSplitStatus::Locked,
            'created_by' => $by->getKey(),
        ]);
        $quantities = $lines->pluck('quantity', 'id');
        foreach ($parts as $p) {
            $row = BillSplitPart::query()->create([
                'bill_split_id' => $split->getKey(),
                ...array_diff_key($p, ['line_ids' => true]),
            ]);
            foreach ($p['line_ids'] as $lineId) {
                $row->lines()->create(['order_line_id' => $lineId, 'quantity' => $quantities[$lineId]]);
            }
        }

        activity('billing')->performedOn($order)->causedBy($by)->event('bill_split')
            ->withProperties(['order' => $order->number, 'mode' => $mode->value, 'guests' => $guests, 'parts' => array_column($parts, 'total')])
            ->log("Bill of order {$order->number} split into {$guests}");

        return $split;
    }

    /** The line after its own discount, unrounded (prototype lineAmt). */
    private function lineAmount(OrderLine $line): string
    {
        $gross = BigDecimal::of($line->unit_price)->plus($line->modifiers_total)->multipliedBy($line->quantity);

        return (string) $gross->minus($gross->multipliedBy($line->discount_percent ?? '0')->dividedBy(100, 10, RoundingMode::HalfUp));
    }
}
