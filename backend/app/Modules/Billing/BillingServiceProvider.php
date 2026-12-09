<?php

namespace App\Modules\Billing;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Billing\Listeners\UseAdvanceOnPaidOrder;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\CashDrawerEvent;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\Shift;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Billing\Policies\PaymentMethodPolicy;
use App\Modules\Billing\Policies\ReasonPolicy;
use App\Modules\Billing\Policies\ShiftPolicy;
use App\Modules\Orders\Events\OrderPaid;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(Reason::class, ReasonPolicy::class);
        Gate::policy(PaymentMethod::class, PaymentMethodPolicy::class);
        Relation::morphMap([
            'receipt' => Receipt::class,
            'advance' => Advance::class,
            'shift' => Shift::class,
            'shift_report' => ShiftReport::class,
            'cash_drawer_event' => CashDrawerEvent::class,
        ]);

        // F8: a paid bill uses the advance it carried.
        Event::listen(OrderPaid::class, UseAdvanceOnPaidOrder::class);

        // Manager PIN tries per terminal, on top of the wrong-PIN lockout in GrantApproval.
        RateLimiter::for('manager-pin', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('manager-pin:terminal:'.CurrentTerminal::from($request)?->getKey()));
    }
}
