<?php

namespace App\Modules\Orders\Rules;

use App\Modules\Orders\Enums\DiscountType;
use Illuminate\Validation\Rule;

/** The order discount's fields, shared by Send and PUT /orders/{order}/discount (F9). */
final class DiscountRules
{
    /** @return array<string, mixed> */
    public static function order(): array
    {
        return [
            'discount' => ['sometimes', 'nullable', 'array'],
            'discount.type' => ['required_with:discount', Rule::enum(DiscountType::class)],
            'discount.value' => ['required_with:discount', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,2', Rule::when(fn ($input): bool => data_get($input, 'discount.type') === DiscountType::Percent->value, ['max:100'])],
            'discount.reason_id' => ['nullable', 'ulid'],
            'discount_approval_id' => ['nullable', 'ulid'],
        ];
    }
}
