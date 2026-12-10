<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F14: stock documents (inventory-plan §5). Each has a header and lines, a status and a number;
 * only posting writes movements, and a posted document is never edited. GRN without a PO
 * (purchase_order_id stays a plain ULID until F16 adds purchase_orders), transfers (requested →
 * sent → received), adjustments (opening stock, waste, staff meal, damage, correction, department
 * issue) and stock counts (expected frozen at snapshot_at). Recipes are here too: F14 makes the
 * hidden one-line recipe of a retail item; F15 adds dish and modifier recipes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('supplier_id')->constrained('suppliers');
            $table->ulid('purchase_order_id')->nullable()->index();
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->string('supplier_invoice_no', 40)->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('status', 10)->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignUlid('created_by')->constrained('users');
            $table->foreignUlid('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'invoice_date']);
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->ulid('purchase_order_line_id')->nullable()->index();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_item_unit_id')->nullable()->constrained('stock_item_units');
            $table->decimal('qty', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('unit_price', 14, 4);
            $table->foreignUlid('tax_rate_id')->nullable()->constrained('tax_rates');
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->string('batch_no', 40)->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->foreign('goods_receipt_line_id')->references('id')->on('goods_receipt_lines');
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('from_location_id')->constrained('stock_locations');
            $table->foreignUlid('to_location_id')->constrained('stock_locations');
            $table->string('status', 10);
            $table->string('note', 255)->nullable();
            $table->foreignUlid('requested_by')->nullable()->constrained('users');
            $table->foreignUlid('sent_by')->nullable()->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->foreignUlid('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['from_location_id', 'status']);
            $table->index(['to_location_id', 'status']);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_item_unit_id')->nullable()->constrained('stock_item_units');
            $table->decimal('qty_requested', 14, 3)->nullable();
            $table->decimal('qty_sent', 14, 3)->nullable();
            $table->decimal('qty_received', 14, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->string('type', 20);
            $table->foreignUlid('department_id')->nullable()->constrained('departments');
            $table->string('status', 10);
            $table->string('note', 255)->nullable();
            $table->foreignUlid('approval_id')->nullable()->constrained('approvals');
            $table->foreignUlid('created_by')->constrained('users');
            $table->foreignUlid('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['stock_location_id', 'type']);
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_adjustment_id')->constrained('stock_adjustments')->cascadeOnDelete();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->foreignUlid('stock_item_unit_id')->nullable()->constrained('stock_item_units');
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->foreignUlid('reason_id')->nullable()->constrained('reasons');
            $table->timestamps();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->string('scope', 10);
            $table->foreignUlid('stock_category_id')->nullable()->constrained('stock_categories');
            $table->boolean('blind')->default(false);
            $table->string('status', 10);
            $table->timestamp('snapshot_at');
            $table->foreignUlid('approval_id')->nullable()->constrained('approvals');
            $table->foreignUlid('created_by')->constrained('users');
            $table->foreignUlid('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['stock_location_id', 'status']);
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->decimal('expected_qty', 14, 3);
            $table->decimal('counted_qty', 14, 3)->nullable();
            $table->decimal('variance_qty', 14, 3)->nullable();
            $table->decimal('variance_cost', 12, 2)->nullable();
            $table->foreignUlid('counted_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['stock_count_id', 'stock_item_id']);
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->ulidMorphs('recipeable');
            $table->smallInteger('version')->default(1);
            $table->decimal('yield_qty', 14, 3)->default(1);
            $table->foreignUlid('yield_unit_id')->nullable()->constrained('units');
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['recipeable_type', 'recipeable_id', 'version']);
            $table->index(['recipeable_type', 'recipeable_id', 'is_active']);
        });

        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->decimal('quantity', 14, 3);
            $table->foreignUlid('unit_id')->constrained('units');
            $table->decimal('waste_percent', 5, 2)->default(0);
            $table->smallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropForeign(['goods_receipt_line_id']);
        });
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
    }
};
