<?php

use App\Modules\Auth\Http\Controllers\LockController;
use App\Modules\Auth\Http\Controllers\PinSignInController;
use App\Modules\Auth\Http\Controllers\StaffListController;
use App\Modules\Auth\Http\Controllers\StaffPhotoController;
use Illuminate\Support\Facades\Route;

/* Sign-in on a terminal (spec §1). Mounted under /api. */

Route::middleware(['auth:sanctum', 'terminal'])->prefix('auth')->name('auth.')->group(function (): void {
    Route::get('staff', StaffListController::class)->name('staff');
    Route::post('pin', PinSignInController::class)->middleware('throttle:pin-sign-in')->name('pin');
    Route::post('lock', LockController::class)->middleware('staff')->name('lock');
});

// <img> can't send the device token, so photos use a relative signed link instead.
Route::get('auth/staff/{user}/photo', StaffPhotoController::class)
    ->middleware('signed:relative')
    ->name('auth.staff.photo');
