<?php

namespace App\Modules\Printing\Policies;

use App\Core\Policies\ManagedByPermission;
use App\Models\User;

/** Admin → Print jobs: look at the print history and print a failed job again. Jobs are never added by hand. */
final class PrintJobPolicy extends ManagedByPermission
{
    protected function permission(): string
    {
        return 'print_jobs.manage';
    }

    public function create(User $user): bool
    {
        return false;
    }
}
