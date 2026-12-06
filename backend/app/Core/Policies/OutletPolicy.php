<?php

namespace App\Core\Policies;

final class OutletPolicy extends ManagedByPermission
{
    protected function permission(): string
    {
        return 'outlets.manage';
    }
}
