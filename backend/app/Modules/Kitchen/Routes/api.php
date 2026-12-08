<?php

use App\Modules\Kitchen\Http\Controllers\OrderTicketsController;
use Illuminate\Support\Facades\Route;

/* Kitchen and bar tickets of an order (spec §5). Mounted under /api. */

Route::middleware(['auth:sanctum', 'terminal', 'staff'])->group(function (): void {
    Route::get('orders/{order}/tickets', [OrderTicketsController::class, 'index'])->name('orders.tickets');
    Route::post('orders/{order}/reprint', [OrderTicketsController::class, 'reprint'])->middleware('idempotent')->name('orders.reprint');
});
