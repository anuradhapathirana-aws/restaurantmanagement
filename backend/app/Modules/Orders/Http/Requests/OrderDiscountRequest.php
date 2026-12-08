<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Rules\DiscountRules;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /api/orders/{order}/discount: {discount: {type, value, reason_id} | null, discount_approval_id}. */
final class OrderDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.bill');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...DiscountRules::order(),
            'discount' => ['present', 'nullable', 'array'],
        ];
    }
}
