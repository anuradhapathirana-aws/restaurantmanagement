<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Shift;
use App\Modules\Billing\Policies\ShiftPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Shift::class, ShiftPolicy::class);
    }
}
