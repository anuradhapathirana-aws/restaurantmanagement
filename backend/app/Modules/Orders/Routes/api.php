<?php

use App\Modules\Orders\Http\Controllers\CustomerLookupController;
use App\Modules\Orders\Http\Controllers\DiscountController;
use App\Modules\Orders\Http\Controllers\SendOrderController;
use App\Modules\Orders\Http\Controllers\ShowOrderController;
use App\Modules\Orders\Http\Controllers\VoidController;
use Illuminate\Support\Facades\Route;

/* Orders on a terminal (spec §2, §3, §5, §9). Mounted under /api. */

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

// F9: discounts and voids on an order already on the server.
Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])->group(function (): void {
    Route::put('orders/{order}/discount', [DiscountController::class, 'order'])->name('orders.discount');
    Route::put('orders/{order}/lines/{line}/discount', [DiscountController::class, 'line'])->name('orders.lines.discount');
    Route::post('orders/{order}/void', [VoidController::class, 'order'])->name('orders.void');
    Route::post('orders/{order}/lines/{line}/void', [VoidController::class, 'line'])->name('orders.lines.void');
});
