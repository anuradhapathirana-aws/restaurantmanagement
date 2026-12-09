<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Modules\Billing\Enums\DrawerEvent;
use Carbon\CarbonInterface;

/**
 * The drawer opened outside a payment (spec §11, Drawer key): a no-sale, logged against the
 * till's open shift and the person who opened it. Append-only.
 *
 * @property string $shift_id
 * @property string $terminal_id
 * @property string $user_id
 * @property DrawerEvent $kind
 * @property string|null $amount
 * @property string|null $note
 * @property CarbonInterface $created_at
 */
class CashDrawerEvent extends CoreModel
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => DrawerEvent::class, 'amount' => 'decimal:2'];
    }
}
