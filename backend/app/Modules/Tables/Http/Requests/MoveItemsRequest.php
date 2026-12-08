<?php

namespace App\Modules\Tables\Http\Requests;

/** POST /api/orders/{order}/move-items: how many of each line, and the table they go to. */
final class MoveItemsRequest extends FloorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'table_id' => ['required', 'ulid'],
            'moves' => ['required', 'array', 'min:1', 'max:200'],
            'moves.*.line_id' => ['required', 'ulid', 'distinct'],
            'moves.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ];
    }
}
