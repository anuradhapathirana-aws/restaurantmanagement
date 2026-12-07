<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PinSignInRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'ulid'],
            'pin' => ['required', 'string', 'regex:/^\d{4,6}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pin.*' => 'That PIN is not right. Try again.',
            'user_id.*' => 'That PIN is not right. Try again.',
        ];
    }
}
