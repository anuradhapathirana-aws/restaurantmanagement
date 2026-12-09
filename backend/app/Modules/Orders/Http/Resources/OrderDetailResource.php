<?php

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Billing\Http\Resources\SplitResource;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\OrderLineModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * An order as the server has it, to open it in the cart on any terminal (F6: tap an occupied
 * table): its header, totals, tables and lines (voided lines left out). Prices are the ones
 * copied at the time of sale.
 *
 * @property Order $resource
 */
final class OrderDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $o = $this->resource;
        $o->load(['lines' => fn ($q) => $q->where('status', '!=', LineStatus::Voided)->orderBy('position'), 'lines.modifiers']);

        return [
            ...OrderResource::make($o)->toArray($request),
            'note' => $o->note,
            'line_discount_total' => $o->line_discount_total,
            'discount' => $o->discount_type === null ? null : [
                'type' => $o->discount_type->value,
                'value' => $o->discount_value,
                'reason_id' => $o->discount_reason_id,
            ],
            'customer_name' => $o->customer_name,
            'bill_printed_at' => $o->bill_printed_at?->toIso8601String(),
            // F10: a split bill with a part paid (locked); a split not paid yet lives on the terminal (D3).
            'split' => ($split = SplitLock::of($o->getKey())) === null ? null : SplitResource::make($split)->toArray($request),
            'opened_at' => $o->created_at?->toIso8601String(),
            'buffet_session_id' => $o->buffet_session_id,
            'adults' => $o->adults,
            'children' => $o->children,
            'tables' => DB::table('order_tables')->where('order_id', $o->getKey())->whereNull('released_at')
                ->orderByDesc('is_primary')->orderBy('joined_at')->pluck('dining_table_id')->all(),
            'lines' => $o->lines->map(fn (OrderLine $l): array => [
                'id' => $l->getKey(),
                'menu_item_id' => $l->menu_item_id,
                'kind' => $l->kind->value,
                'guest_kind' => $l->guest_kind?->value,
                'code' => $l->item_code,
                'name' => $l->item_name,
                'quantity' => $l->quantity,
                'unit_price' => $l->unit_price,
                'modifiers' => $l->modifiers->map(fn (OrderLineModifier $m): array => [
                    'id' => $m->modifier_id,
                    'name' => $m->name,
                    'price_delta' => $m->price_delta,
                ])->values()->all(),
                'note' => $l->note,
                'station_id' => $l->station_id,
                'status' => $l->status->value,
                'ticket' => $l->ticket_number,
                'tax_rate_id' => $l->tax_rate_id,
                'tax_rate' => $l->tax_rate,
                'discount_percent' => $l->discount_percent,
            ])->values()->all(),
        ];
    }
}
