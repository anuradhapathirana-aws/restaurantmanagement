<?php

use App\Modules\Orders\Http\Controllers\CustomerLookupController;
use Illuminate\Support\Facades\Route;

/* Orders on a terminal (spec §2, §3). Mounted under /api. */

// A read, but POST: the phone number travels in the body, so it never lands in access logs.
Route::middleware(['auth:sanctum', 'terminal', 'staff', 'throttle:customer-lookup'])
    ->post('customers/lookup', CustomerLookupController::class)
    ->name('customers.lookup');
