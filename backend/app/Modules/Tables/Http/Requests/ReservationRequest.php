<?php

namespace App\Modules\Tables\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A change to a booking (spec §8). Cancel, no-show and change tables need reservations.book
 * (cashier, manager); seating the guests, a walk-in and reprinting the advance receipt need
 * reservations.seat (every POS role), owner D4. Subclasses add their fields.
 */
class ReservationRequest extends FormRequest
{
    /** The permission this request needs. */
    protected string $permission = 'reservations.seat';

    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can($this->permission);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
