<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\BaseModel;

/**
 * Someone the hotel buys stock from (F14 basic; F16 adds the items and prices they sell).
 * Switched off, never deleted.
 *
 * @property string $code
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $tax_reg_no
 * @property int $payment_terms_days
 * @property bool $is_active
 */
class Supplier extends BaseModel
{
    protected $attributes = ['is_active' => true, 'payment_terms_days' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
