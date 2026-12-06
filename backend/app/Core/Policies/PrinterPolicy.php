<?php

namespace App\Core\Policies;

final class PrinterPolicy extends ManagedByPermission
{
    protected function permission(): string
    {
        return 'printers.manage';
    }
}
