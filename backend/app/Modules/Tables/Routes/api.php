<?php

use App\Modules\Tables\Http\Controllers\FloorActionsController;
use App\Modules\Tables\Http\Controllers\FloorController;
use App\Modules\Tables\Http\Controllers\ReservationsController;
use Illuminate\Support\Facades\Route;

/* The floor plan (spec §6) and table reservations (spec §8). Mounted under /api; loaded only with the Tables module on. */

Route::middleware(['auth:sanctum', 'terminal', 'staff'])->group(function (): void {
    Route::get('tables', FloorController::class)->name('tables.index');
    Route::get('reservations', [ReservationsController::class, 'index'])->name('reservations.index');

    Route::middleware('idempotent')->group(function (): void {
        Route::post('tables/merge', [FloorActionsController::class, 'merge'])->name('tables.merge');
        Route::post('tables/{table}/seat', [FloorActionsController::class, 'seat'])->name('tables.seat');
        Route::post('orders/{order}/move-table', [FloorActionsController::class, 'moveTable'])->name('orders.move-table');
        Route::post('orders/{order}/move-items', [FloorActionsController::class, 'moveItems'])->name('orders.move-items');
        Route::post('orders/{order}/separate-tables', [FloorActionsController::class, 'separate'])->name('orders.separate-tables');
        Route::post('orders/{order}/release', [FloorActionsController::class, 'release'])->name('orders.release');

        Route::post('reservations', [ReservationsController::class, 'store'])->name('reservations.store');
        Route::post('reservations/{reservation}/seat', [ReservationsController::class, 'seat'])->name('reservations.seat');
        Route::post('reservations/{reservation}/walk-in', [ReservationsController::class, 'walkIn'])->name('reservations.walk-in');
        Route::post('reservations/{reservation}/no-show', [ReservationsController::class, 'noShow'])->name('reservations.no-show');
        Route::post('reservations/{reservation}/cancel', [ReservationsController::class, 'cancel'])->name('reservations.cancel');
        Route::put('reservations/{reservation}/tables', [ReservationsController::class, 'tables'])->name('reservations.tables');
        Route::post('reservations/{reservation}/advance-receipt', [ReservationsController::class, 'receipt'])->name('reservations.advance-receipt');
    });
});
