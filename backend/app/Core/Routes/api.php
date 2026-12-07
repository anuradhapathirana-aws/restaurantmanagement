<?php

use App\Core\Http\Controllers\PairTerminalController;
use App\Core\Http\Controllers\TerminalConfigController;
use App\Core\Http\Controllers\TerminalSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Core terminal API, mounted under /api by CoreServiceProvider.
| POS writes in modules use the middleware ['auth:sanctum', 'terminal', 'staff', 'idempotent']
| ('staff' = the PIN-signed-in person, from the Auth module, F1).
*/

Route::post('terminal/pair', PairTerminalController::class)
    ->middleware('throttle:terminal-pairing')
    ->name('terminal.pair');

Route::middleware(['auth:sanctum', 'terminal'])->prefix('terminal')->name('terminal.')->group(function (): void {
    Route::get('config', TerminalConfigController::class)->name('config');
    Route::get('settings', TerminalSettingsController::class)->name('settings');
});
