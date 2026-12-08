<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/orders/{order}/void and …/lines/{line}/void: {approval_id}, from POST /api/approvals. */
final class VoidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.bill');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'approval_id' => ['required', 'ulid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['approval_id.*' => 'This needs a manager\'s approval. Ask a manager again.'];
    }
}
