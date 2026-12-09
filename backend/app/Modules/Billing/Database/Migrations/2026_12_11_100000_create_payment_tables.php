<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F10: payment methods (admin-editable), split bills, payments and receipts (database-plan.md,
 * schema.dbml). Payments and receipts are append-only money rows. A split is saved with the
 * payment of its first part and is locked from then on (F10 D3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 40);
            $table->string('kind', 15);
            $table->string('reference_label', 40)->nullable();
            $table->boolean('allows_change')->default(false);
            $table->boolean('opens_drawer')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bill_splits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('orders');
            $table->string('mode', 10);
            $table->unsignedTinyInteger('parts');
            $table->string('status', 10);
            $table->foreignUlid('created_by')->constrained('users');
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });

        Schema::create('bill_split_parts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_split_id')->constrained('bill_splits')->cascadeOnDelete();
            $table->unsignedTinyInteger('part_no');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_amount', 12, 2);
            $table->decimal('service_amount', 12, 2);
            $table->decimal('tax_amount', 12, 2);
            $table->decimal('total', 12, 2);
            $table->timestamp('paid_at')->nullable();

            $table->unique(['bill_split_id', 'part_no']);
        });

        Schema::create('bill_split_part_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bill_split_part_id')->constrained('bill_split_parts')->cascadeOnDelete();
            $table->foreignUlid('order_line_id')->constrained('order_lines');
            $table->unsignedSmallInteger('quantity');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->foreignUlid('order_id')->nullable()->constrained('orders');
            $table->foreignUlid('bill_split_part_id')->nullable()->constrained('bill_split_parts');
            // Charge to room and folio settlements: the foreign key comes with Rooms (F12, F18).
            $table->ulid('room_booking_id')->nullable()->index();
            $table->foreignUlid('shift_id')->constrained('shifts');
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('payment_method_id')->constrained('payment_methods');
            $table->decimal('amount', 12, 2);
            $table->decimal('tendered', 12, 2)->nullable();
            $table->decimal('change_given', 12, 2)->default(0);
            $table->decimal('rounding_amount', 12, 2)->default(0);
            $table->string('reference', 60)->nullable();
            $table->string('status', 10)->default('completed');
            $table->foreignUlid('received_by')->constrained('users');
            $table->timestamp('created_at')->nullable();

            $table->index('order_id');
            $table->index(['shift_id', 'payment_method_id']);
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('number', 20)->unique();
            $table->foreignUlid('order_id')->nullable()->constrained('orders');
            $table->foreignUlid('bill_split_part_id')->nullable()->constrained('bill_split_parts');
            $table->ulid('room_booking_id')->nullable();
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('shift_id')->constrained('shifts');
            $table->decimal('total', 12, 2);
            $table->decimal('change_given', 12, 2)->default(0);
            $table->foreignUlid('issued_by')->constrained('users');
            $table->timestamp('issued_at');
            $table->unsignedSmallInteger('reprint_count')->default(0);

            $table->index('order_id');
            $table->index('shift_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignUlid('receipt_id')->nullable()->after('bill_split_part_id')->constrained('receipts');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_id');
        });
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('bill_split_part_lines');
        Schema::dropIfExists('bill_split_parts');
        Schema::dropIfExists('bill_splits');
        Schema::dropIfExists('payment_methods');
    }
};
