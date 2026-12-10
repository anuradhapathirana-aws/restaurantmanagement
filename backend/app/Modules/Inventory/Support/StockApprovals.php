<?php

namespace App\Modules\Inventory\Support;

use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Models\Approval;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The manager PIN on a large stock adjustment or count (F14 D1, inventory-plan §5, §11).
 * Worth more than its threshold (inventory.adjustment_approval_threshold /
 * count_approval_threshold), a document needs someone with inventory.approve: the person
 * posting it, or a manager who enters their PIN with a reason. Either way an approvals row
 * (no terminal, no shift) records who approved what, for how much.
 *
 * Wrong PINs count per person posting, with the sign-in lockout's settings, and are logged.
 * Call approver() before the posting transaction, so a wrong PIN's log entry is kept.
 */
final class StockApprovals
{
    public const WRONG_PIN = 'That PIN is not right. Try again.';

    public const NO_REASON = 'Say why the manager approves it.';

    public function __construct(private readonly SettingsRepository $settings) {}

    /** True when this value needs a manager and the person posting isn't one. */
    public function needed(BigDecimal|string $value, string $thresholdKey, User $by): bool
    {
        return $this->aboveThreshold($value, $thresholdKey) && ! $by->can('inventory.approve');
    }

    /**
     * The manager behind a PIN; null when no PIN was given.
     *
     * @throws ValidationException a wrong PIN, or too many of them
     */
    public function approver(User $by, ?string $pin): ?User
    {
        $pin = trim((string) $pin);
        if ($pin === '') {
            return null;
        }

        $settings = $this->settings->for();
        $key = 'stock-approval-pin:'.$by->getKey();

        // Counted before the check, as at sign-in: tries sent together can't all slip past the limit.
        if (RateLimiter::hit($key, $settings->int('security.pin_lockout_minutes') * 60) > $settings->int('security.pin_max_attempts')) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw ValidationException::withMessages(['pin' => 'Too many wrong PINs. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.']);
        }

        $manager = User::query()->where('is_active', true)->where('pin_lookup', User::pinLookup($pin))->first();
        if ($manager === null || ! Hash::check($pin, (string) $manager->getRawOriginal('pin')) || ! $manager->can('inventory.approve')) {
            activity('inventory')->causedBy($by)->event('approval-pin-wrong')->log('Wrong manager PIN on a stock document');

            throw ValidationException::withMessages(['pin' => self::WRONG_PIN]);
        }

        RateLimiter::clear($key);

        return $manager;
    }

    /**
     * The approval a document worth $value needs, written now; null when it is within the threshold.
     *
     * @throws ValidationException no manager behind it, or no reason with a PIN
     */
    public function record(Model $document, ApprovalAction $action, BigDecimal|string $value, string $thresholdKey, User $by, ?User $approver, ?string $reason): ?Approval
    {
        if (! $this->aboveThreshold($value, $thresholdKey)) {
            return null;
        }

        $reason = trim((string) $reason);
        if ($by->can('inventory.approve')) {
            $approver = $by;
        } elseif ($approver === null) {
            $currency = (string) $this->settings->for()->string('locale.currency_symbol');
            throw ValidationException::withMessages(['pin' => sprintf(
                'This is worth %s %s, above the %s %s limit. Ask a manager to enter their PIN.',
                $currency, number_format((float) (string) BigDecimal::of($value)->toScale(2), 2),
                $currency, number_format((float) $this->settings->for()->money($thresholdKey), 2),
            )]);
        } elseif ($reason === '') {
            throw ValidationException::withMessages(['approval_reason' => self::NO_REASON]);
        }

        return Approval::query()->create([
            'action' => $action,
            'approvable_type' => $document->getMorphClass(),
            'approvable_id' => $document->getKey(),
            'reason_text' => $reason === '' ? null : Str::limit($reason, 250),
            'amount' => (string) BigDecimal::of($value)->toScale(2),
            'requested_by' => $by->getKey(),
            'approved_by' => $approver->getKey(),
        ]);
    }

    private function aboveThreshold(BigDecimal|string $value, string $thresholdKey): bool
    {
        return BigDecimal::of($value)->abs()->isGreaterThan($this->settings->for()->money($thresholdKey));
    }
}
