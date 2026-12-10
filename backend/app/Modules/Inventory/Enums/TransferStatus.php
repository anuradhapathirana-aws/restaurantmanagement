<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * A transfer's state (inventory-plan §5): requested (editable) → sent (stock leaves the source)
 * → received (stock arrives at the target). Only a requested transfer can be cancelled.
 */
enum TransferStatus: string implements HasColor, HasIcon, HasLabel
{
    case Requested = 'requested';
    case Sent = 'sent';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Sent => 'Sent',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested => 'warning',
            self::Sent => 'info',
            self::Received => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Requested => Heroicon::OutlinedClipboardDocumentList,
            self::Sent => Heroicon::OutlinedTruck,
            self::Received => Heroicon::OutlinedCheckBadge,
            self::Cancelled => Heroicon::OutlinedXCircle,
        };
    }
}
