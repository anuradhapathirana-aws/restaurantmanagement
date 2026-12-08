<?php

namespace App\Modules\Kds\Http\Resources;

use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ticket card (spec §5, prototype kdsCard): the slip's words plus where it is on the board.
 * Load it with TicketPaper::RELATIONS.
 *
 * @mixin KitchenTicket
 */
final class KdsTicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $paper = app(TicketPaper::class)->for($this->resource);

        return [
            'id' => $this->getKey(),
            'number' => $this->number,
            'station_id' => $this->station_id,
            'status' => $this->status->value,
            'is_void' => $paper['is_void'],
            'sent_at' => $this->sent_at->toIso8601String(),
            'label' => $paper['label'],
            'type_label' => $paper['type_label'],
            'guests' => $paper['guests'],
            'lines' => $paper['lines'],
        ];
    }
}
