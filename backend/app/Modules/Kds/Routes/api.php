<?php

use App\Modules\Kds\Http\Controllers\KdsTicketsController;
use Illuminate\Support\Facades\Route;

/* Kitchen and bar display (spec §5, F5 D3). Mounted under /api; loaded only with the Kds module on. */

Route::middleware(['auth:sanctum', 'terminal', 'kitchen_screen'])->prefix('kds')->group(function (): void {
    Route::get('tickets', [KdsTicketsController::class, 'index'])->name('kds.tickets');
    Route::post('tickets/{ticket}/advance', [KdsTicketsController::class, 'advance'])->middleware('idempotent')->name('kds.tickets.advance');
});
