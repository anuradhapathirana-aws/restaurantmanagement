<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F8: advances (deposits) for table reservations, and later room bookings (database-plan §5.6,
 * schema.dbml). A customer deposit, never a sale: cash-up (F11) reads it by the shift that took it
 * and the shift that used, refunded or kept it. The amount never changes; only its status settles.
 * returned_amount: the part of a used advance paid back because it was bigger than the bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('number', 20)->unique();
            $table->ulidMorphs('advanceable');
            $table->decimal('amount', 12, 2);
            $table->foreignUlid('payment_method_id')->constrained('payment_methods');
            $table->string('reference', 60)->nullable();
            $table->string('status', 10);
            $table->foreignUlid('shift_id')->constrained('shifts');
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('taken_by')->constrained('users');
            $table->foreignUlid('used_on_order_id')->nullable()->constrained('orders');
            $table->timestamp('used_at')->nullable();
            $table->decimal('returned_amount', 12, 2)->default(0);
            $table->foreignUlid('settled_shift_id')->nullable()->constrained('shifts');
            $table->foreignUlid('settled_by')->nullable()->constrained('users');
            $table->foreignUlid('refund_approval_id')->nullable()->constrained('approvals');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['shift_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advances');
    }
};
