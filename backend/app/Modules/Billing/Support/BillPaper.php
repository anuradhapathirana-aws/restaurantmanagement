<?php

namespace App\Modules\Billing\Support;

use App\Core\Models\Terminal;
use App\Core\Settings\ResolvedSettings;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Menu\Models\TaxRate;
use App\Modules\Orders\Enums\DiscountType;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\OrderTaxLine;
use App\Modules\Orders\Support\OrderLabel;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;

/**
 * What a bill or receipt says (spec §10, prototype paperBill), in one place for the POS (Bill
 * printed, Payment complete) and the printer (BillRenderer):
 *
 *   logo / address / Tel / "Receipt B01-001087" or "Bill, order A-0119" + time / label, guests: n /
 *   Cashier: Nimali, POS-01 / lines (- options, Discount 10%) / Subtotal, Item discounts, Order
 *   discount 10%, Service charge 10%, VAT 18%, TOTAL LKR, Rounding / Guest 1 pays / tenders, Change /
 *   footer
 *
 * Amounts are decimal strings; the POS and the printer format them.
 */
final class BillPaper
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @return array{kind: string, number: string, heading: string, time: string, date: string, label: string, guests: int, staff: string, terminal: string,
     *               business: array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool},
     *               lines: list<array{quantity: int, name: string, amount: string, options: list<string>, discount_percent: string|null, discount_amount: string|null}>,
     *               subtotal: string, item_discounts: string|null, order_discount: array{label: string, amount: string}|null, service: array{label: string, amount: string}|null,
     *               taxes: list<array{label: string, amount: string}>, total: string, rounding: string|null, advance: array{number: string, amount: string, returned: string|null}|null, balance: string|null,
     *               part: array{label: string, amount: string}|null, tenders: list<array{name: string, amount: string}>, change: string|null, footer: string|null}
     */
    public function for(Order $order, Terminal $terminal, User $staff, ?Receipt $receipt = null): array
    {
        $s = $this->settings->for($terminal);
        $at = ($receipt !== null ? $receipt->issued_at : ($order->bill_printed_at ?? now()))->timezone((string) config('app.timezone'));
        $lines = $order->lines()->where('status', '!=', LineStatus::Voided)->with('modifiers')->get();
        $payments = $receipt === null ? collect() : $receipt->payments()->with('method')->get();
        $part = $receipt?->part;
        $advance = BigDecimal::of($order->advance_applied ?? '0')->isZero() ? null
            : Advance::query()->where('used_on_order_id', $order->getKey())->first();
        $rounding = BigDecimal::of($order->rounding_amount)->plus($payments->reduce(fn (BigDecimal $a, Payment $p): BigDecimal => $a->plus($p->rounding_amount), BigDecimal::zero()));

        return [
            'kind' => $receipt === null ? 'bill' : 'receipt',
            'number' => $receipt === null ? $order->number : $receipt->number,
            'heading' => $receipt === null ? "Bill, order {$order->number}" : "Receipt {$receipt->number}",
            'time' => $this->time($at, $s->string('locale.time_format') === '12h'),
            'date' => $at->format('d/m/Y'),
            'label' => OrderLabel::for($order),
            'guests' => $order->guests,
            'staff' => $staff->shortName(),
            'terminal' => $terminal->code,
            'business' => self::business($s),
            'lines' => $lines->map(fn (OrderLine $l): array => [
                'quantity' => $l->quantity,
                'name' => $l->item_name,
                'amount' => (string) BigDecimal::of($l->unit_price)->plus($l->modifiers_total)->multipliedBy($l->quantity)->toScale(2),
                'options' => $l->modifiers->pluck('name')->values()->all(),
                'discount_percent' => BigDecimal::of($l->discount_percent ?? '0')->isZero() ? null : $this->percent((string) $l->discount_percent),
                'discount_amount' => BigDecimal::of($l->discount_amount ?? '0')->isZero() ? null : (string) $l->discount_amount,
            ])->values()->all(),
            'subtotal' => $order->subtotal,
            'item_discounts' => BigDecimal::of($order->line_discount_total)->isZero() ? null : $order->line_discount_total,
            'order_discount' => BigDecimal::of($order->discount_amount)->isZero() ? null : [
                'label' => 'Order discount'.($order->discount_type === DiscountType::Percent ? ' '.$this->percent((string) $order->discount_value).'%' : ''),
                'amount' => $order->discount_amount,
            ],
            'service' => BigDecimal::of($order->service_amount)->isZero() ? null : [
                'label' => 'Service charge '.$this->percent($order->service_rate).'%',
                'amount' => $order->service_amount,
            ],
            'taxes' => $this->taxes($order),
            'total' => $order->total,
            'rounding' => $rounding->isZero() ? null : (string) $rounding->toScale(2),
            // F8: "Advance paid ADV-000231 -5,000.00", "Advance returned 3,312.60" (D5) and BALANCE LKR
            'advance' => $advance === null ? null : [
                'number' => $advance->number,
                'amount' => $order->advance_applied,
                'returned' => $this->returned($order),
            ],
            'balance' => $advance === null ? null : $order->balance_due,
            'part' => $part === null ? null : ['label' => $part->label(), 'amount' => $part->total],
            'tenders' => $payments->map(fn (Payment $p): array => [
                'name' => $p->method->name,
                'amount' => $p->tendered ?? $p->amount,
            ])->values()->all(),
            'change' => $receipt === null || BigDecimal::of($receipt->change_given)->isZero() ? null : $receipt->change_given,
            'footer' => $s->string('receipts.footer'),
        ];
    }

    /** The part of the advance bigger than the bill, returned to the guest (spec §8), or null. */
    private function returned(Order $order): ?string
    {
        $over = BigDecimal::of($order->advance_applied ?? '0')->minus($order->total);

        return $over->isPositive() ? (string) $over->toScale(2) : null;
    }

    /**
     * The business block at the top of every slip (bill, receipt, advance receipt).
     *
     * @return array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool}
     */
    public static function business(ResolvedSettings $s): array
    {
        return [
            'name' => $s->string('business.name'),
            'legal_name' => $s->string('business.legal_name'),
            'address' => $s->string('business.address'),
            'phone' => $s->string('business.phone'),
            'tax_reg_no' => $s->string('business.tax_reg_no'),
            'header_lines' => array_map('strval', $s->list('receipts.header_lines')),
            'show_logo' => $s->bool('receipts.show_logo'),
        ];
    }

    /** @return list<array{label: string, amount: string}> one per rate, by the rate's name ("VAT 18%") */
    private function taxes(Order $order): array
    {
        $taxLines = $order->taxLines()->get();
        $names = TaxRate::withTrashed()->whereKey($taxLines->pluck('tax_rate_id'))->pluck('name', 'id');

        return $taxLines->map(fn (OrderTaxLine $t): array => [
            'label' => $names[$t->tax_rate_id] ?? 'Tax '.$this->percent($t->rate).'%',
            'amount' => $t->tax_amount,
        ])->values()->all();
    }

    /** "10" from "10.00", "12.5" from "12.50". */
    private function percent(string $value): string
    {
        return rtrim(rtrim($value, '0'), '.') ?: '0';
    }

    private function time(CarbonInterface $at, bool $twelveHour): string
    {
        return $at->format($twelveHour ? 'g:i A' : 'H:i');
    }
}
