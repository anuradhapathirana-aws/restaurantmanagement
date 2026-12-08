<?php

namespace App\Modules\Printing\Transport;

use App\Core\Models\Printer;
use RuntimeException;

/** Sends ready ESC/POS bytes to a printer. Tests swap in a fake that keeps what was sent. */
interface PrinterTransport
{
    /** @throws RuntimeException when the printer can't be reached */
    public function send(Printer $printer, string $bytes): void;
}
