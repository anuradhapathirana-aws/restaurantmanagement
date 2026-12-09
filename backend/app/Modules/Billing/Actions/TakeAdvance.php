<?php

namespace App\Modules\Billing\Actions;

use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Billing\Contracts\HoldsAdvance;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Shifts;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Takes an advance for a booking (spec §8: "Take LKR 4,000 and reserve"), inside the caller's
 * transaction: its ADV- number, the method (cash, card or bank transfer), and the till's open
 * shift, so cash-up (F11) counts a cash advance in the drawer. Held until the bill uses it.
 */
final class TakeAdvance
{
    public const NO_SHIFT = 'Open a shift before taking an advance. Lock the terminal and sign in again.';

    public const NO_METHOD = 'This payment method can\'t be used for an advance.';

    public const NO_AMOUNT = 'Enter the advance amount.';

    /** Advances are taken in cash, by card or by bank transfer (prototype RES_METHODS). */
    public const KINDS = [PaymentMethodKind::Cash, PaymentMethodKind::Card, PaymentMethodKind::Bank];

    public function __construct(
        private readonly TakeNumber $numbers,
        private readonly Shifts $shifts,
    ) {}

    /** @throws ValidationException */
    public function handle(Model&HoldsAdvance $for, Terminal $terminal, User $by, string $methodCode, string $amount): Advance
    {
        $amount = BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
        if ($amount->isLessThanOrEqualTo(0)) {
            throw ValidationException::withMessages(['advance' => self::NO_AMOUNT]);
        }

        $method = PaymentMethod::query()->where('code', $methodCode)->where('is_active', true)->first();
        if ($method === null || ! in_array($method->kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['method' => self::NO_METHOD]);
        }

        $shift = $this->shifts->openOn($terminal) ?? throw ValidationException::withMessages(['advance' => self::NO_SHIFT]);

        return Advance::query()->create([
            'advanceable_type' => $for->getMorphClass(),
            'advanceable_id' => $for->getKey(),
            'outlet_id' => $terminal->outlet_id,
            'number' => $this->numbers->handle(DocumentType::Advance),
            'amount' => (string) $amount,
            'payment_method_id' => $method->getKey(),
            'status' => AdvanceStatus::Held,
            'shift_id' => $shift->getKey(),
            'terminal_id' => $terminal->getKey(),
            'taken_by' => $by->getKey(),
        ]);
    }
}
