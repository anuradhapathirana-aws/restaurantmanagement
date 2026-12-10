<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F14: inventory master data (inventory-plan §3, schema.dbml INVENTORY). Units, stock categories,
 * stock items and their packs, stock locations and the per-item location settings, departments
 * (cost centres for department issues) and suppliers (basic; F16 adds supplier items and POs).
 * Also links the existing hooks: stations.stock_location_id (column from F5) and the new
 * outlets.default_stock_location_id. Runs even with Inventory off, so switching it on needs no
 * database work.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 10)->unique();
            $table->string('name', 30);
            $table->string('dimension', 10);
            $table->decimal('factor_to_base', 14, 6);
            $table->boolean('is_base')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('parent_id')->nullable()->constrained('stock_categories');
            $table->string('name', 60);
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->foreignUlid('stock_category_id')->constrained('stock_categories');
            $table->string('kind', 15)->index();
            $table->foreignUlid('base_unit_id')->constrained('units');
            $table->string('barcode', 32)->nullable()->unique();
            $table->boolean('track_batches')->default(false);
            $table->smallInteger('shelf_life_days')->nullable();
            $table->decimal('avg_cost', 14, 4)->default(0);
            $table->decimal('last_cost', 14, 4)->default(0);
            $table->foreignUlid('purchase_tax_rate_id')->nullable()->constrained('tax_rates');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_item_units', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->string('label', 40);
            $table->decimal('factor_to_base', 14, 3);
            $table->string('barcode', 32)->nullable()->unique();
            $table->boolean('is_purchase_default')->default(false);
            $table->boolean('is_count_default')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 60);
            $table->string('kind', 10);
            $table->foreignUlid('outlet_id')->nullable()->constrained('outlets');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_item_locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->foreignUlid('stock_location_id')->constrained('stock_locations')->cascadeOnDelete();
            $table->decimal('par_level', 14, 3)->nullable();
            $table->decimal('reorder_level', 14, 3)->nullable();
            $table->decimal('reorder_qty', 14, 3)->nullable();
            $table->string('bin', 20)->nullable();
            $table->boolean('is_stocked')->default(true);
            $table->timestamps();

            $table->unique(['stock_item_id', 'stock_location_id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('contact_name', 80)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_reg_no', 30)->nullable();
            $table->smallInteger('payment_terms_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('stations', function (Blueprint $table) {
            $table->foreign('stock_location_id')->references('id')->on('stock_locations');
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->foreignUlid('default_stock_location_id')->nullable()->after('kind')->constrained('stock_locations');
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_stock_location_id');
        });
        Schema::table('stations', function (Blueprint $table) {
            $table->dropForeign(['stock_location_id']);
        });
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('stock_item_locations');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('stock_item_units');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('stock_categories');
        Schema::dropIfExists('units');
    }
};
