<?php

namespace App\Modules\Tables\Http\Requests;

/** PUT /api/reservations/{reservation}/tables: Change tables (owner D3). */
final class ChangeReservationTablesRequest extends ManageReservationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'table_ids' => ['present', 'array', 'max:50'],
            'table_ids.*' => ['ulid'],
        ];
    }
}
