<?php

use App\Modules\Orders\Http\Controllers\CustomerLookupController;
use App\Modules\Orders\Http\Controllers\SendOrderController;
use App\Modules\Orders\Http\Controllers\ShowOrderController;
use Illuminate\Support\Facades\Route;

/* Orders on a terminal (spec §2, §3, §5). Mounted under /api. */

// A read, but POST: the phone number travels in the body, so it never lands in access logs.
Route::middleware(['auth:sanctum', 'terminal', 'staff', 'throttle:customer-lookup'])
    ->post('customers/lookup', CustomerLookupController::class)
    ->name('customers.lookup');

Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])
    ->post('orders/send', SendOrderController::class)
    ->name('orders.send');

Route::middleware(['auth:sanctum', 'terminal', 'staff'])
    ->get('orders/{order}', ShowOrderController::class)
    ->name('orders.show');
