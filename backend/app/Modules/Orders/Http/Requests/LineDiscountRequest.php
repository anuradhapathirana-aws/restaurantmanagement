<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /api/orders/{order}/lines/{line}/discount: {discount_percent, discount_approval_id}. */
final class LineDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.bill');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'discount_approval_id' => ['nullable', 'ulid'],
        ];
    }
}
