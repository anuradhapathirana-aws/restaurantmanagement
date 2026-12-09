<?php

namespace App\Modules\Tables\Http\Requests;

use App\Modules\Auth\CurrentStaff;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/reservations: Reserve a table (spec §8). Shapes only: the Action checks the fields in
 * the prototype's order and gives its message ("Enter the guest name.", "Choose a table." …).
 * Cashiers and managers book: the advance needs a cash drawer (owner D4).
 */
final class BookReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('reservations.book');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'save_guest' => ['sometimes', 'boolean'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'guests' => ['required', 'integer', 'min:1', 'max:255'],
            'table_ids' => ['present', 'array', 'max:50'],
            'table_ids.*' => ['ulid'],
            'note' => ['nullable', 'string', 'max:255'],
            'advance' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'method' => ['required', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.*' => 'Choose today or a later date.',
            'time.*' => 'Choose a time from the list.',
            'advance.*' => 'Enter the advance amount.',
            'method.*' => 'Choose how the advance is paid.',
        ];
    }
}
