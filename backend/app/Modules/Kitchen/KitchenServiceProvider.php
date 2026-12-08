<?php

namespace App\Modules\Kitchen;

use App\Modules\Kitchen\Models\KitchenTicket;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/** Kitchen (F5, always on): KOT/BOT tickets and their numbers. */
final class KitchenServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // print_jobs.printable_type stores this short name, not the class (schema.dbml).
        Relation::morphMap(['kitchen_ticket' => KitchenTicket::class]);
    }
}
