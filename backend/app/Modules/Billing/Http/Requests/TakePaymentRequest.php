<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Support\SplitCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/orders/{order}/payments: {amount_due, part?, split?: {mode, guests, assign}, tenders: [{method, amount, reference?}]}.
 * tenders may be empty only when nothing is left to pay (an advance covers the bill, spec §8).
 * Only staff who may take payment (orders.pay: cashiers and managers, not waiters).
 */
final class TakePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.pay');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount_due' => ['nullable', 'decimal:0,2', 'min:0'],
            'part' => ['nullable', 'integer', 'min:1', 'max:'.SplitCalculator::MAX_GUESTS],
            'split' => ['nullable', 'array'],
            'split.mode' => ['required_with:split', Rule::in(['equal', 'by_item'])],
            'split.guests' => ['required_with:split', 'integer', 'min:'.SplitCalculator::MIN_GUESTS, 'max:'.SplitCalculator::MAX_GUESTS],
            'split.assign' => ['nullable', 'array'],
            'split.assign.*' => ['integer', 'min:0', 'max:'.(SplitCalculator::MAX_GUESTS - 1)],
            'tenders' => ['present', 'array', 'max:10'],
            'tenders.*.method' => ['required', 'string', 'max:20'],
            'tenders.*.amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'tenders.*.reference' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tenders.present' => 'Choose how the guest pays.',
            'tenders.*.amount.*' => 'Enter an amount to pay.',
            'tenders.*.reference.max' => 'Keep the reference to 60 characters.',
        ];
    }
}
