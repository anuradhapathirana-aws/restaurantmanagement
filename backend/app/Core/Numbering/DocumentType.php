<?php

namespace App\Core\Numbering;

/**
 * Human-readable document numbers, with the prototype's formats:
 * A-0119, KOT-0038, B01-001087, ADV-000231, RS-0012, BK-0230, Z-0042.
 */
enum DocumentType: string
{
    case Order = 'order';
    case KitchenTicket = 'kitchen_ticket';
    case Receipt = 'receipt';
    case Advance = 'advance';
    case Reservation = 'reservation';
    case RoomBooking = 'room_booking';
    case ZReport = 'z_report';

    /** global = one sequence for the installation; terminal / station = one per terminal or station. */
    public function scopeType(): string
    {
        return match ($this) {
            self::Receipt => 'terminal',
            self::KitchenTicket => 'station',
            default => 'global',
        };
    }

    /** The prefix of a new sequence. Receipts use the terminal's bill prefix; tickets the station's. */
    public function defaultPrefix(): ?string
    {
        return match ($this) {
            self::Order => 'A-',
            self::Advance => 'ADV-',
            self::Reservation => 'RS-',
            self::RoomBooking => 'BK-',
            self::ZReport => 'Z-',
            self::Receipt, self::KitchenTicket => null,
        };
    }

    public function padding(): int
    {
        return match ($this) {
            self::Receipt, self::Advance => 6,
            default => 4,
        };
    }
}
