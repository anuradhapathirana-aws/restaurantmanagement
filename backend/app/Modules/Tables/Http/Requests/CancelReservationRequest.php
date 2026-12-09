<?php

namespace App\Modules\Tables\Http\Requests;

/** POST /api/reservations/{reservation}/cancel: Keep advance, or Refund with a manager's approval. */
final class CancelReservationRequest extends ManageReservationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'refund' => ['required', 'boolean'],
            'approval_id' => ['nullable', 'ulid'],
        ];
    }
}
