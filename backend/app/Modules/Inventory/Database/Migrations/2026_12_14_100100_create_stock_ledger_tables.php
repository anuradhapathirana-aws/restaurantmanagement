<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F14: the stock ledger (inventory-plan §2, §8). stock_movements is append-only: a mistake is
 * fixed with a reversing row. stock_levels is the cached balance per item and location, updated
 * in the same transaction as each movement under lockForUpdate. The unique index on
 * (source, item, type) makes posting and sale deduction idempotent. stock_batches stays empty
 * until batches are switched on (F17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->decimal('on_hand', 14, 3)->default(0);
            $table->timestamp('last_movement_at')->nullable();
            $table->timestamps();

            $table->unique(['stock_item_id', 'stock_location_id']);
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->string('batch_no', 40)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('qty_remaining', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            // FK added with goods_receipt_lines (next migration).
            $table->ulid('goods_receipt_line_id')->nullable()->index();
            $table->timestamps();

            $table->index(['stock_item_id', 'stock_location_id', 'expiry_date'], 'stock_batches_item_location_expiry_index');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->foreignUlid('stock_batch_id')->nullable()->constrained('stock_batches');
            $table->string('type', 20);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('total_cost', 12, 2);
            $table->string('source_type', 60);
            $table->ulid('source_id');
            $table->foreignUlid('department_id')->nullable()->constrained('departments');
            $table->date('business_date');
            $table->timestamp('occurred_at');
            $table->foreignUlid('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->nullable();

            $table->index(['stock_item_id', 'stock_location_id', 'occurred_at'], 'stock_movements_item_location_occurred_index');
            $table->unique(['source_type', 'source_id', 'stock_item_id', 'type'], 'stock_movements_source_unique');
            $table->index(['stock_location_id', 'business_date']);
            $table->index(['type', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_batches');
        Schema::dropIfExists('stock_levels');
    }
};
