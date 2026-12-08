<?php

namespace App\Modules\Tables\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/** A floor-plan write: staff who may send orders (orders.bill, F6 D7). Subclasses add their fields. */
class FloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.bill');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
