<?php

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Billing\Models\Advance;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OrderLabel;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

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
            // F8: a seated reservation's advance ("Advance ADV-000231 −5,000.00", then Balance due).
            'advance' => BigDecimal::of($o->advance_applied ?? '0')->isZero() ? null : [
                'number' => Advance::query()->where('used_on_order_id', $o->getKey())->value('number'),
                'amount' => $o->advance_applied,
                'reservation_id' => $o->table_reservation_id,
                // "RS-0012 is reserved again with its advance." after a void. Read by table name: the
                // Tables module is optional, and its migrations always run.
                'reservation' => $o->table_reservation_id === null ? null
                    : DB::table('table_reservations')->where('id', $o->table_reservation_id)->value('number'),
            ],
        ];
    }
}
