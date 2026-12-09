<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Enums\ApprovalAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/approvals: the approval dialog (spec §9). No PIN = "Approve as" the signed-in manager. */
final class GrantApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = CurrentStaff::user($this);

        return match ($this->input('action')) {
            ApprovalAction::RefundAdvance->value => $user->can('reservations.book'),
            ApprovalAction::CloseShift->value => $user->can('cashup.close'),
            default => $user->can('orders.bill'),
        };
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $action = $this->input('action');

        return [
            'action' => ['required', Rule::in([ApprovalAction::Discount->value, ApprovalAction::VoidLine->value, ApprovalAction::VoidOrder->value, ApprovalAction::RefundAdvance->value, ApprovalAction::CloseShift->value])],
            'order_id' => [Rule::requiredIf(! in_array($action, [ApprovalAction::RefundAdvance->value, ApprovalAction::CloseShift->value], true)), 'nullable', 'ulid'],
            'advance_id' => [Rule::requiredIf($action === ApprovalAction::RefundAdvance->value), 'nullable', 'ulid'],
            'line_id' => [Rule::requiredIf($action === ApprovalAction::VoidLine->value), 'nullable', 'ulid'],
            'reason_id' => ['required', 'ulid'],
            'pin' => ['nullable', 'string', 'regex:/^\d{4,6}$/'],
            'discount' => [Rule::requiredIf($action === ApprovalAction::Discount->value), 'nullable', 'array'],
            'discount.type' => [Rule::requiredIf($action === ApprovalAction::Discount->value), Rule::in($this->filled('line_id') ? ['percent'] : ['percent', 'amount'])],
            'discount.value' => [Rule::requiredIf($action === ApprovalAction::Discount->value), 'numeric', 'gt:0', 'max:9999999', 'decimal:0,2'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason_id.*' => 'Pick a reason.',
            'pin.*' => 'That PIN is not right. Try again.',
        ];
    }
}
