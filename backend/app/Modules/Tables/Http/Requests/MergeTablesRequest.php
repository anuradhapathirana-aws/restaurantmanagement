<?php

namespace App\Modules\Tables\Http\Requests;

/** POST /api/tables/merge: the tables in the order they were tapped. */
final class MergeTablesRequest extends FloorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'table_ids' => ['required', 'array', 'min:2', 'max:30'],
            'table_ids.*' => ['required', 'ulid', 'distinct'],
        ];
    }
}
