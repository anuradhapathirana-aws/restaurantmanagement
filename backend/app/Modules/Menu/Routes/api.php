<?php

use App\Modules\Menu\Http\Controllers\MenuController;
use Illuminate\Support\Facades\Route;

/* The terminal's menu cache (spec §2). Mounted under /api. */

Route::middleware(['auth:sanctum', 'terminal'])->get('menu', MenuController::class)->name('menu');
