<?php

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Shift $resource */
final class ShiftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $shift = $this->resource;

        return [
            'id' => $shift->getKey(),
            'terminal_id' => $shift->terminal_id,
            'status' => $shift->status->value,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'opened_by' => [
                'id' => $shift->opened_by,
                'short' => $shift->openedBy->shortName(),
            ],
            'opening_float' => $shift->opening_float,
        ];
    }
}
