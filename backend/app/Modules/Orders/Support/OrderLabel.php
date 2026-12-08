<?php

namespace App\Modules\Orders\Support;

use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * The order's name on tickets and screens, as the POS shows it (prototype orderLabelRaw,
 * pos-app guest.ts orderLabel): "Takeaway Nimal", "Lunch buffet A-0119", "PickMe PM-58213".
 * "Table T7 + T8" when the order sits at tables (F6). Rooms (F12) add their own label.
 */
final class OrderLabel
{
    public static function for(Order $order): string
    {
        $type = $order->order_type;
        $nameOrNo = trim((string) $order->customer_name) ?: $order->number;

        $label = match ($type) {
            // With tables on, the table names the order (F6); without, the typed name or the no.
            OrderType::DineIn => match (true) {
                ($tables = self::tableCodes($order)) !== [] => 'Table '.implode(' + ', $tables),
                app(Modules::class)->isEnabled('Tables') => $type->getLabel(),
                default => "{$type->getLabel()} {$nameOrNo}",
            },
            OrderType::Buffet => ($order->buffet_session_id !== null
                ? BuffetSession::withTrashed()->whereKey($order->buffet_session_id)->value('name').' buffet'
                : $type->getLabel())." {$nameOrNo}",
            OrderType::Pickup => "{$type->getLabel()} {$nameOrNo}".($order->pickup_at !== null ? ' at '.$order->pickup_at->format('H:i') : ''),
            OrderType::RoomService => $type->getLabel(),
            OrderType::PickMe, OrderType::UberEats => "{$type->getLabel()} ".(trim((string) $order->external_ref) ?: $order->number),
            default => "{$type->getLabel()} {$nameOrNo}",
        };

        return rtrim($label);
    }

    /**
     * The tables the order sits at now, in floor order. Read straight from the tables, which
     * are always migrated (empty when the Tables module is off).
     *
     * @return list<string>
     */
    public static function tableCodes(Order $order): array
    {
        /** @var list<string> */
        return DB::table('order_tables')
            ->join('dining_tables', 'dining_tables.id', '=', 'order_tables.dining_table_id')
            ->join('floor_sections', 'floor_sections.id', '=', 'dining_tables.floor_section_id')
            ->where('order_tables.order_id', $order->getKey())
            ->whereNull('order_tables.released_at')
            ->orderBy('floor_sections.sort')->orderBy('dining_tables.sort')->orderBy('dining_tables.code')
            ->pluck('dining_tables.code')->all();
    }
}
