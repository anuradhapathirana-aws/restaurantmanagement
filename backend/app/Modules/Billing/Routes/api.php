<?php

use App\Modules\Billing\Http\Controllers\ApprovalController;
use App\Modules\Billing\Http\Controllers\BillController;
use App\Modules\Billing\Http\Controllers\OpenShiftController;
use App\Modules\Billing\Http\Controllers\PaymentController;
use App\Modules\Billing\Http\Controllers\PaymentMethodsController;
use App\Modules\Billing\Http\Controllers\ReasonsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])->group(function (): void {
    Route::post('shifts', OpenShiftController::class)->name('shifts.open');
});

// F9: reason chips (cached on the terminal) and manager approvals. An approval is not idempotent:
// a repeat writes a second approval for the same decision, which does no harm.
Route::middleware(['auth:sanctum', 'terminal'])->get('reasons', ReasonsController::class)->name('reasons');
Route::middleware(['auth:sanctum', 'terminal', 'staff', 'throttle:manager-pin'])
    ->post('approvals', ApprovalController::class)
    ->name('approvals.grant');

// F10: payment methods (cached on the terminal), Print bill and payments.
Route::middleware(['auth:sanctum', 'terminal'])->get('payment-methods', PaymentMethodsController::class)->name('payment-methods');
Route::middleware(['auth:sanctum', 'terminal', 'staff', 'idempotent'])->group(function (): void {
    Route::post('orders/{order}/bill', BillController::class)->name('orders.print-bill');
    Route::post('orders/{order}/payments', PaymentController::class)->name('orders.payments');
});
