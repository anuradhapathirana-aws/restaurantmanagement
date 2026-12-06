<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** network = ESC/POS over TCP (port 9100); windows = a printer installed on the Windows PC, such as the POS Lite USB counter printer (host = the Windows printer name). */
enum PrinterConnection: string implements HasLabel
{
    case Network = 'network';
    case Windows = 'windows';

    public function getLabel(): string
    {
        return match ($this) {
            self::Network => 'Network (TCP 9100)',
            self::Windows => 'Windows printer (USB)',
        };
    }
}
