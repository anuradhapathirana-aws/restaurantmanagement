<?php

namespace App\Modules\Orders;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Orders and their guests (F2, F3), discounts and voids (F9). */
final class OrdersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // approvals.approvable_type stores these short names, not the classes (F9).
        Relation::morphMap(['order' => Order::class, 'order_line' => OrderLine::class]);

        // The saved-guest lookup answers one exact phone number; the limits keep it from being used to probe
        // numbers. Per terminal per minute here (typing); per person per hour in CustomerLookupController,
        // because Laravel runs throttle middleware before the staff session is known.
        RateLimiter::for('customer-lookup', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('customer-lookup:terminal:'.CurrentTerminal::from($request)?->getKey()));
    }
}
