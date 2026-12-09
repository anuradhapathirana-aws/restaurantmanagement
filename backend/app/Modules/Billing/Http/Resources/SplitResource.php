<?php

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\BillSplit;
use App\Modules\Billing\Models\BillSplitPart;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved (locked) split bill: its parts and which are paid. The cart shows them with Pay buttons.
 *
 * @property BillSplit $resource
 */
final class SplitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $split = $this->resource;
        $split->loadMissing('splitParts');

        return [
            'mode' => $split->mode->value,
            'guests' => $split->parts,
            'locked' => true,
            'parts' => $split->splitParts->map(fn (BillSplitPart $p): array => [
                'part' => $p->part_no,
                'label' => $p->label(),
                'amount' => $p->total,
                'paid' => $p->paid_at !== null,
            ])->values()->all(),
        ];
    }
}
