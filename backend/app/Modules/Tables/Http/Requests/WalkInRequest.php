<?php

namespace App\Modules\Tables\Http\Requests;

/** POST /api/reservations/{reservation}/walk-in: the reserved table to give to a walk-in. */
final class WalkInRequest extends ReservationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['table_id' => ['required', 'ulid']];
    }
}
