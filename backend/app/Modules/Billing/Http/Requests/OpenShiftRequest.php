<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

final class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('create', Shift::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // A decimal string, up to 7 whole digits (the float keypad's limit), more than 0.
        return [
            'opening_float' => ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'opening_float.*' => 'Enter the opening float.',
        ];
    }
}
