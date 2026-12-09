<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/cashup/close (spec §11): the drawer count, note by note, and the manager's approval. */
final class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('cashup.close');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // The count keypad takes 4 digits a denomination (prototype `ck`).
        return [
            'counts' => ['required', 'array', 'min:1', 'max:30'],
            'counts.*.denomination' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'counts.*.quantity' => ['required', 'integer', 'min:0', 'max:9999'],
            'approval_id' => ['required', 'ulid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'counts.*' => 'Count the drawer first.',
            'approval_id.*' => 'This needs a manager\'s approval. Ask a manager again.',
        ];
    }
}
