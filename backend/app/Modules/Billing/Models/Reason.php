<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\BaseModel;
use App\Modules\Billing\Enums\ReasonContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * A reason chip in a POS dialog ("Customer changed mind"), edited in Admin → Reasons. Switched
 * off, never deleted: approvals keep pointing at it.
 *
 * @property ReasonContext $context
 * @property string $label
 * @property int $sort
 * @property bool $is_active
 * @property string|null $stock_action Inventory, void reasons: 'return' or 'waste', what a void does to the stock of a sent line (F15)
 * @property string|null $updated_by
 */
class Reason extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'context' => ReasonContext::class,
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Active chips of one dialog, in their order.
     *
     * @param  Builder<Reason>  $query
     * @return Builder<Reason>
     */
    public function scopeChipsFor(Builder $query, ReasonContext $context): Builder
    {
        return $query->where('context', $context)->where('is_active', true)->orderBy('sort')->orderBy('label');
    }
}
