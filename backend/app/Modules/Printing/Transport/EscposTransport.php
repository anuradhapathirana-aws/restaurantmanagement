<?php

namespace App\Modules\Printing\Transport;

use App\Core\Enums\PrinterConnection;
use App\Core\Models\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use RuntimeException;
use Throwable;

/**
 * Network printers: raw ESC/POS over TCP (port 9100) on the hotel LAN. Windows printers: a
 * printer installed on the server PC (the POS Lite USB counter printer), by its Windows name.
 */
final class EscposTransport implements PrinterTransport
{
    /** Seconds to wait for a printer to answer, so a dead printer doesn't hold the queue. */
    public const TIMEOUT = 5;

    public function send(Printer $printer, string $bytes): void
    {
        try {
            $connector = $this->connect($printer);
            try {
                $connector->write($bytes);
            } finally {
                $connector->finalize();
            }
        } catch (Throwable $e) {
            throw new RuntimeException("{$printer->name} ({$printer->address()}): {$e->getMessage()}", previous: $e);
        }
    }

    private function connect(Printer $printer): PrintConnector
    {
        return match ($printer->connection) {
            PrinterConnection::Network => new NetworkPrintConnector($printer->host, $printer->port ?? 9100, self::TIMEOUT),
            PrinterConnection::Windows => new WindowsPrintConnector($printer->host),
        };
    }
}
