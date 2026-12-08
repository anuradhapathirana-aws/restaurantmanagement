<?php

namespace App\Modules\Orders\Support;

use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Orders\Models\Order;

/**
 * The order's name on tickets and screens, as the POS shows it (prototype orderLabelRaw,
 * pos-app guest.ts orderLabel): "Takeaway Nimal", "Lunch buffet A-0119", "PickMe PM-58213".
 * Tables (F6) and rooms (F12) add their own labels when they are built.
 */
final class OrderLabel
{
    public static function for(Order $order): string
    {
        $type = $order->order_type;
        $nameOrNo = trim((string) $order->customer_name) ?: $order->number;

        $label = match ($type) {
            // With tables on, the table names the order (F6); without, the typed name or the no.
            OrderType::DineIn => app(Modules::class)->isEnabled('Tables') ? $type->getLabel() : "{$type->getLabel()} {$nameOrNo}",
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
}
