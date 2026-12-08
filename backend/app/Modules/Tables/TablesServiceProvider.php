<?php

namespace App\Modules\Tables;

use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Listeners\FreeTablesOfVoidedOrder;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use App\Modules\Tables\Policies\TablesPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Tables (optional; off in POS Lite): the floor plan, seat, merge, move (F6); a void frees the table (F9). */
final class TablesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(FloorSection::class, TablesPolicy::class);
        Gate::policy(DiningTable::class, TablesPolicy::class);

        Event::listen(OrderVoided::class, FreeTablesOfVoidedOrder::class);
    }
}
