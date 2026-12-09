<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Auth\StaffDirectory;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Shifts;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/approvals (spec §9, prototype approval()): a manager approves one discount or void,
 * or (spec §8) refunding a reservation's advance, or (spec §11) closing the till's shift.
 *
 * - With a PIN: the active staff member of this outlet behind it (pin_lookup, then the bcrypt
 *   PIN) who holds approvals.grant. Any other PIN is "not right", so it never tells whose PIN
 *   it was. Wrong PINs count per terminal, with the sign-in lockout's settings.
 * - Without a PIN: the signed-in person approves it themselves, if they hold approvals.grant
 *   ("Approve as Ruwan").
 *
 * The approval names its subject by the terminal-made id (F5 D2): a discount on an order not
 * sent yet has no row on the server. A subject that is on the server is checked here, before
 * the PIN: it must be this outlet's, still open, and (for a line void) sent. Its value comes
 * from the server; the terminal's amount counts only for an order the server has never seen.
 */
final class GrantApproval
{
    public const WRONG_PIN = 'That PIN is not right. Try again.';

    public const NOT_MANAGER = 'Ask a manager to enter their PIN.';

    public function __construct(
        private readonly StaffDirectory $directory,
        private readonly SettingsRepository $settings,
        private readonly Shifts $shifts,
    ) {}

    /**
     * @param  array{action: string, order_id?: string|null, advance_id?: string|null, line_id?: string|null, reason_id: string, pin?: string|null,
     *               discount?: array{type: string, value: string|int|float}|null, amount?: string|int|float|null}  $data  validated (GrantApprovalRequest)
     *
     * @throws ValidationException
     */
    public function handle(Terminal $terminal, User $requestedBy, array $data): Approval
    {
        $action = ApprovalAction::from($data['action']);
        $reason = Reason::query()->chipsFor($action->reasonContext())->find($data['reason_id']);
        if ($reason === null) {
            throw ValidationException::withMessages(['reason_id' => 'Pick a reason.']);
        }

        [$subjectType, $subjectId, $amount] = $this->subject($terminal, $action, $data);
        $approver = $this->approver($terminal, $requestedBy, $data['pin'] ?? null);

        $discount = $data['discount'] ?? null;

        return Approval::query()->create([
            'action' => $action,
            'approvable_type' => $subjectType,
            'approvable_id' => $subjectId,
            'reason_id' => $reason->getKey(),
            'reason_text' => $reason->label,
            'amount' => $amount,
            'details' => $discount === null ? null : [
                'type' => $discount['type'],
                'value' => (string) BigDecimal::of((string) $discount['value'])->toScale(2),
            ],
            'requested_by' => $requestedBy->getKey(),
            'approved_by' => $approver->getKey(),
            'terminal_id' => $terminal->getKey(),
            'shift_id' => $this->shifts->openOn($terminal)?->getKey(),
        ])->setRelation('approvedBy', $approver);
    }

    /**
     * @param  array{action: string, order_id?: string|null, advance_id?: string|null, line_id?: string|null, amount?: string|int|float|null}  $data
     * @return array{0: 'order'|'order_line'|'advance'|'shift', 1: string, 2: string|null} type, id, amount
     *
     * @throws ValidationException
     */
    private function subject(Terminal $terminal, ApprovalAction $action, array $data): array
    {
        if ($action === ApprovalAction::RefundAdvance) {
            return $this->advance($terminal, (string) ($data['advance_id'] ?? ''));
        }

        if ($action === ApprovalAction::CloseShift) {
            $shift = $this->shifts->openOn($terminal)
                ?? throw ValidationException::withMessages(['shift' => TakePayment::NO_SHIFT]);

            return ['shift', $shift->getKey(), null];
        }

        $order = Order::query()->find($data['order_id'] ?? '');
        $lineId = $data['line_id'] ?? null;

        if ($order !== null) {
            if ($order->outlet_id !== $terminal->outlet_id) {
                throw ValidationException::withMessages(['order_id' => 'This order belongs to another outlet.']);
            }
            if (! in_array($order->status, [OrderStatus::Open, OrderStatus::BillPrinted], true)) {
                throw ValidationException::withMessages(['order_id' => 'This order is no longer open. Refresh and try again.']);
            }
        }

        if ($action === ApprovalAction::VoidLine) {
            $line = $order === null ? null : OrderLine::query()->where('order_id', $order->getKey())->find($lineId);
            if ($line === null || $line->status !== LineStatus::Sent) {
                throw ValidationException::withMessages(['line_id' => 'This item was not sent. Remove it instead.']);
            }

            return ['order_line', $line->getKey(), $line->line_total];
        }

        if ($action === ApprovalAction::VoidOrder) {
            $amount = $order !== null ? $order->total : (string) BigDecimal::of((string) ($data['amount'] ?? 0))->toScale(2);

            return ['order', (string) $data['order_id'], $amount];
        }

        return $lineId !== null ? ['order_line', $lineId, null] : ['order', (string) $data['order_id'], null];
    }

    /**
     * Refunding a held advance of this outlet (spec §8: "Approve the refund"); the amount is the server's.
     *
     * @return array{0: 'advance', 1: string, 2: string}
     *
     * @throws ValidationException
     */
    private function advance(Terminal $terminal, string $advanceId): array
    {
        $advance = Advance::query()->find($advanceId);
        if ($advance === null || $advance->outlet_id !== $terminal->outlet_id || $advance->status !== AdvanceStatus::Held) {
            throw ValidationException::withMessages(['advance_id' => 'This advance can no longer be refunded. Refresh and try again.']);
        }

        return ['advance', $advance->getKey(), $advance->amount];
    }

    /** @throws ValidationException */
    private function approver(Terminal $terminal, User $requestedBy, ?string $pin): User
    {
        if ($pin === null || $pin === '') {
            if (! $requestedBy->can('approvals.grant')) {
                throw ValidationException::withMessages(['pin' => self::NOT_MANAGER]);
            }

            return $requestedBy;
        }

        $settings = $this->settings->for($terminal);
        $key = 'approval-pin:'.$terminal->getKey();
        $lockoutSeconds = $settings->int('security.pin_lockout_minutes') * 60;

        // Counted before the check, as at sign-in: tries sent together can't all slip past the limit.
        if (RateLimiter::hit($key, $lockoutSeconds) > $settings->int('security.pin_max_attempts')) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw ValidationException::withMessages([
                'pin' => 'Too many wrong PINs. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.',
            ])->status(423);
        }

        $manager = $this->directory->forTerminal($terminal)->where('pin_lookup', User::pinLookup($pin))->first();
        if ($manager === null || ! Hash::check($pin, (string) $manager->getRawOriginal('pin')) || ! $manager->can('approvals.grant')) {
            activity('billing')->causedBy($requestedBy)->event('approval-pin-wrong')
                ->withProperties(['terminal' => $terminal->code])
                ->log('Wrong manager PIN');

            throw ValidationException::withMessages(['pin' => self::WRONG_PIN]);
        }

        RateLimiter::clear($key);

        return $manager;
    }
}
