<?php

namespace App\Core\Outlets\Actions;

use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;

/**
 * Give an outlet a row for every order type, in tab order, with the prototype's
 * service charge (10% on Dine-in, Buffet and Room service, SERVICE_RATE). Existing rows
 * are kept. Room service starts off when the Rooms module is off.
 */
final class AddOrderTypes
{
    /** @var list<OrderType> */
    public const SERVICE_CHARGED = [OrderType::DineIn, OrderType::Buffet, OrderType::RoomService];

    public const DEFAULT_SERVICE_RATE = '10.00';

    public function __construct(private readonly Modules $modules) {}

    public function handle(Outlet $outlet): void
    {
        $rooms = $this->modules->isEnabled('Rooms');

        foreach (OrderType::cases() as $sort => $type) {
            $outlet->orderTypes()->firstOrCreate(['order_type' => $type], [
                'is_enabled' => $type !== OrderType::RoomService || $rooms,
                'service_charge_rate' => in_array($type, self::SERVICE_CHARGED, true) ? self::DEFAULT_SERVICE_RATE : '0.00',
                'sort' => $sort,
            ]);
        }
    }
}
