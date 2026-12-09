<?php

namespace App\Modules\Orders\Actions;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Billing\Support\DiscountLimit;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * A line's Discount % (spec §9, prototype setLineDisc), inside the caller's transaction: Send for
 * an unsent line, SetLineDiscount for one already on the server. A new discount above the cashier
 * limit needs a manager: the signed-in manager, or the approval the terminal got for this line and
 * this percent. The server checks the limit again whatever the terminal showed. The caller
 * recalculates the order.
 */
final class ApplyLineDiscount
{
    public const SWITCHED_OFF = 'Discounts on single items are switched off.';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly DiscountLimit $limit,
        private readonly Approvals $approvals,
    ) {}

    /**
     * @return bool whether the discount changed
     *
     * @throws ValidationException
     */
    public function handle(OrderLine $line, string $percent, ?string $approvalId, Terminal $terminal, User $by, string $field = 'discount_percent'): bool
    {
        $new = BigDecimal::of($percent)->toScale(2);
        $old = BigDecimal::of($line->discount_percent ?? '0');
        if ($new->isEqualTo($old)) {
            return false;
        }
        SplitLock::assertOpen($line->order_id, SplitLock::DISCOUNT, $field);

        if ($new->isPositive() && ! $this->settings->for($terminal)->bool('discounts.allow_line_discount')) {
            throw ValidationException::withMessages([$field => self::SWITCHED_OFF]);
        }

        $approval = null;
        if (DiscountLimit::isOver('percent', (string) $new, '0', $this->limit->percentFor($terminal)) && ! $by->can('approvals.grant')) {
            $approval = $this->approvals->check($approvalId, ApprovalAction::Discount, 'order_line', $line->getKey(), $terminal, ['type' => 'percent', 'value' => (string) $new]);
        }

        $line->forceFill(['discount_percent' => (string) $new, 'discount_approval_id' => $approval?->getKey()])->save();

        activity('orders')->performedOn($line)->causedBy($by)->event('line_discount')
            ->withProperties([
                'order_id' => $line->order_id,
                'item' => $line->item_name,
                'old' => (string) $old->toScale(2),
                'new' => (string) $new,
                'reason' => $approval?->reason_text,
                'approved_by' => $approval?->approvedBy->shortName(),
                'terminal' => $terminal->code,
            ])
            ->log($new->isZero() ? "Discount removed from {$line->item_name}" : "{$new}% discount on {$line->item_name}");

        return true;
    }
}
