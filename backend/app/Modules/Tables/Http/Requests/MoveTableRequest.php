<?php

namespace App\Modules\Tables\Http\Requests;

/** POST /api/orders/{order}/move-table: the free table to move to. */
final class MoveTableRequest extends FloorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['table_id' => ['required', 'ulid']];
    }
}
