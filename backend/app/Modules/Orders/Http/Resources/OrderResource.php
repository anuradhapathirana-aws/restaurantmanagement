<?php

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OrderLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order's header and official totals (decimal strings; the POS shows these after Send).
 *
 * @property Order $resource
 */
final class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $o = $this->resource;

        return [
            'id' => $o->getKey(),
            'number' => $o->number,
            'label' => OrderLabel::for($o),
            'order_type' => $o->order_type->value,
            'status' => $o->status->value,
            'guests' => $o->guests,
            'subtotal' => $o->subtotal,
            'discount_amount' => $o->discount_amount,
            'service_amount' => $o->service_amount,
            'tax_amount' => $o->tax_amount,
            'total' => $o->total,
            'rounding_amount' => $o->rounding_amount,
            'balance_due' => $o->balance_due,
        ];
    }
}
