<?php

namespace App\Modules\Tables;

use App\Core\Settings\SettingsCatalogue;
use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Listeners\CompleteReservationOfPaidOrder;
use App\Modules\Tables\Listeners\FreeTablesOfClosedOrder;
use App\Modules\Tables\Listeners\ReopenReservationOfVoidedOrder;
use App\Modules\Tables\Listeners\ShowBillPrinted;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Policies\TablesPolicy;
use App\Modules\Tables\Settings\ReservationSettings;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Tables (optional; off in POS Lite): the floor plan, seat, merge, move (F6); a void or a payment
 * frees the table (F9, F10), a printed bill shows on it (F10); table reservations with an advance
 * and their settings tab (F8).
 */
final class TablesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend(SettingsCatalogue::class, function (SettingsCatalogue $catalogue): SettingsCatalogue {
            $catalogue->register(new ReservationSettings);

            return $catalogue;
        });
    }

    public function boot(): void
    {
        Gate::policy(FloorSection::class, TablesPolicy::class);
        Gate::policy(DiningTable::class, TablesPolicy::class);
        Relation::morphMap(['table_reservation' => TableReservation::class]);

        Event::listen(OrderVoided::class, FreeTablesOfClosedOrder::class);
        Event::listen(OrderVoided::class, ReopenReservationOfVoidedOrder::class);
        Event::listen(OrderPaid::class, FreeTablesOfClosedOrder::class);
        Event::listen(OrderPaid::class, CompleteReservationOfPaidOrder::class);
        Event::listen(BillPrinted::class, ShowBillPrinted::class);
    }
}
