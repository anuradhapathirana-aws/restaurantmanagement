<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\BillSplitStatus;
use App\Modules\Billing\Models\BillSplit;
use Illuminate\Validation\ValidationException;

/**
 * Once a part of a split bill is paid, the split is locked (spec §10): no item, discount or void
 * change until every part is paid. The POS says the same before it calls the server (prototype
 * splitGuard); the server checks again.
 */
final class SplitLock
{
    public const ITEMS = 'Part of this bill is already paid. Take the remaining payments before changing it.';

    public const DISCOUNT = 'Part of this bill is already paid. Discounts are closed for it.';

    public const VOID_ORDER = 'Part of this bill is already paid, so it cannot be voided here.';

    public const VOID_LINE = 'Part of this bill is already paid. Take the remaining payments first.';

    public static function of(string $orderId): ?BillSplit
    {
        return BillSplit::query()->where('order_id', $orderId)->where('status', BillSplitStatus::Locked)->first();
    }

    /** @throws ValidationException */
    public static function assertOpen(string $orderId, string $message, string $field = 'order'): void
    {
        if (self::of($orderId) !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
