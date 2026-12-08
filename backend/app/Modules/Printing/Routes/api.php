<?php

use App\Modules\Printing\Http\Controllers\PrintAgainController;
use Illuminate\Support\Facades\Route;

/* Printing (F5). Mounted under /api. */

Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])
    ->post('print-jobs/{job}/retry', PrintAgainController::class)
    ->name('print-jobs.retry');
