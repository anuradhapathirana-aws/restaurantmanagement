<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/customers/lookup: the order screen's roles only (pos.use), one phone number. */
final class CustomerLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('pos.use');
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30'],
        ];
    }
}
