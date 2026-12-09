<?php

namespace App\Modules\Tables;

use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Listeners\FreeTablesOfClosedOrder;
use App\Modules\Tables\Listeners\ShowBillPrinted;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use App\Modules\Tables\Policies\TablesPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Tables (optional; off in POS Lite): the floor plan, seat, merge, move (F6); a void or a payment frees the table (F9, F10), a printed bill shows on it (F10). */
final class TablesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(FloorSection::class, TablesPolicy::class);
        Gate::policy(DiningTable::class, TablesPolicy::class);

        Event::listen(OrderVoided::class, FreeTablesOfClosedOrder::class);
        Event::listen(OrderPaid::class, FreeTablesOfClosedOrder::class);
        Event::listen(BillPrinted::class, ShowBillPrinted::class);
    }
}
