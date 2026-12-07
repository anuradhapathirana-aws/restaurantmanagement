<?php

use App\Modules\Billing\Http\Controllers\OpenShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])->group(function (): void {
    Route::post('shifts', OpenShiftController::class)->name('shifts.open');
});
