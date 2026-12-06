<?php

namespace App\Core\Policies;

final class TerminalPolicy extends ManagedByPermission
{
    protected function permission(): string
    {
        return 'terminals.manage';
    }
}
