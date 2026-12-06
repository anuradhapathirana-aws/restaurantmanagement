<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** Order types (prototype TYPES), in tab order. */
enum OrderType: string implements HasLabel
{
    case DineIn = 'dine_in';
    case Buffet = 'buffet';
    case Takeaway = 'takeaway';
    case Pickup = 'pickup';
    case Delivery = 'delivery';
    case PickMe = 'pickme';
    case UberEats = 'ubereats';
    case RoomService = 'room_service';

    public function getLabel(): string
    {
        return match ($this) {
            self::DineIn => 'Dine-in',
            self::Buffet => 'Buffet',
            self::Takeaway => 'Takeaway',
            self::Pickup => 'Pickup',
            self::Delivery => 'Delivery',
            self::PickMe => 'PickMe',
            self::UberEats => 'Uber Eats',
            self::RoomService => 'Room service',
        };
    }
}
