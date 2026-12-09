<?php

namespace App\Modules\Orders\Actions;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Billing\Support\DiscountLimit;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Orders\Enums\DiscountType;
use App\Modules\Orders\Models\Order;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * The order discount (spec §9, prototype disc-apply / disc-remove), inside the caller's
 * transaction, on an order whose totals are current (its line discounts count for the limit).
 * Percent off, or an amount off what is left after line discounts. Above the cashier limit a
 * manager approves: the signed-in manager, or the approval the terminal got for this order and
 * this value. null removes it. The caller recalculates the order.
 */
final class ApplyOrderDiscount
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly DiscountLimit $limit,
        private readonly Approvals $approvals,
    ) {}

    /**
     * @param  array{type: string, value: string|int|float, reason_id?: string|null}|null  $discount
     * @return bool whether the discount changed
     *
     * @throws ValidationException
     */
    public function handle(Order $order, ?array $discount, ?string $approvalId, Terminal $terminal, User $by): bool
    {
        if ($discount === null) {
            return $this->remove($order, $terminal, $by);
        }

        $type = DiscountType::from($discount['type']);
        $value = BigDecimal::of((string) $discount['value'])->toScale(2);
        $reasonId = $discount['reason_id'] ?? null;
        if ($type === $order->discount_type && $order->discount_value !== null && $value->isEqualTo($order->discount_value) && $reasonId === $order->discount_reason_id) {
            return false;
        }
        SplitLock::assertOpen($order->getKey(), SplitLock::DISCOUNT, 'discount');

        $reason = $reasonId === null ? null : Reason::query()->chipsFor(ReasonContext::Discount)->find($reasonId);
        if ($reason === null && $this->settings->for($terminal)->bool('discounts.require_reason')) {
            throw ValidationException::withMessages(['discount.reason_id' => 'Pick a reason.']);
        }

        $base = (string) BigDecimal::of($order->subtotal)->minus($order->line_discount_total);
        $approval = null;
        if (DiscountLimit::isOver($type->value, (string) $value, $base, $this->limit->percentFor($terminal)) && ! $by->can('approvals.grant')) {
            $approval = $this->approvals->check($approvalId, ApprovalAction::Discount, 'order', $order->getKey(), $terminal, ['type' => $type->value, 'value' => (string) $value]);
        }

        $old = $this->describe($order);
        $order->forceFill([
            'discount_type' => $type,
            'discount_value' => (string) $value,
            'discount_reason_id' => $reason?->getKey(),
            'discount_approval_id' => $approval?->getKey(),
        ])->save();

        activity('orders')->performedOn($order)->causedBy($by)->event('discount_applied')
            ->withProperties([
                'old' => $old,
                'new' => $this->describe($order),
                'reason' => $reason?->label,
                'approved_by' => $approval?->approvedBy->shortName(),
                'terminal' => $terminal->code,
            ])
            ->log("Discount on order {$order->number}: {$this->describe($order)}");

        return true;
    }

    private function remove(Order $order, Terminal $terminal, User $by): bool
    {
        if ($order->discount_type === null) {
            return false;
        }
        SplitLock::assertOpen($order->getKey(), SplitLock::DISCOUNT, 'discount');

        $old = $this->describe($order);
        $order->forceFill(['discount_type' => null, 'discount_value' => null, 'discount_reason_id' => null, 'discount_approval_id' => null])->save();

        activity('orders')->performedOn($order)->causedBy($by)->event('discount_removed')
            ->withProperties(['old' => $old, 'terminal' => $terminal->code])
            ->log("Discount removed from order {$order->number}");

        return true;
    }

    /** "10% off" / "LKR 500.00 off", or null */
    private function describe(Order $order): ?string
    {
        return match ($order->discount_type) {
            DiscountType::Percent => "{$order->discount_value}% off",
            DiscountType::Amount => "{$order->discount_value} off",
            null => null,
        };
    }
}
