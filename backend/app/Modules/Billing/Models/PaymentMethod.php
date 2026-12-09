<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\BaseModel;
use App\Modules\Billing\Enums\PaymentMethodKind;
use Illuminate\Database\Eloquent\Builder;

/**
 * A payment method chip on the POS (Cash, Visa, Bank transfer…), edited in Admin → Payment
 * methods. Switched off, never deleted: payments keep pointing at it.
 *
 * @property string $code
 * @property string $name
 * @property PaymentMethodKind $kind
 * @property string|null $reference_label
 * @property bool $allows_change only cash
 * @property bool $opens_drawer
 * @property int $sort
 * @property bool $is_active
 * @property string|null $updated_by
 */
class PaymentMethod extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => PaymentMethodKind::class,
            'allows_change' => 'boolean',
            'opens_drawer' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Active methods in their chip order.
     *
     * @param  Builder<PaymentMethod>  $query
     * @return Builder<PaymentMethod>
     */
    public function scopeChips(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('name');
    }
}
