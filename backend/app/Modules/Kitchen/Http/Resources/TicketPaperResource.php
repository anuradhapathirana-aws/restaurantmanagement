<?php

namespace App\Modules\Kitchen\Http\Resources;

use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ticket as the paper slip shows it (TicketPaper). Load TicketPaper::RELATIONS first.
 *
 * @property KitchenTicket $resource
 */
final class TicketPaperResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return app(TicketPaper::class)->for($this->resource);
    }
}
