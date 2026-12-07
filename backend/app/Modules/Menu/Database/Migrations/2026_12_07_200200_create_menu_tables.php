<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F2: the menu (database-plan.md §5.4).
 * - Popular is not a category: it is menu_item_outlet.popular_sort.
 * - menu_item_outlet: where a dish is sold, which station makes it there, sold out (F20).
 * - menu_item_prices: optional overrides; the most specific match wins, else base_price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->string('name', 60);
            $table->char('code_digit', 1)->nullable();
            $table->char('colour_light', 7);
            $table->char('colour_dark', 7);
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->foreignUlid('menu_category_id')->constrained('menu_categories');
            $table->char('code', 3)->unique();
            $table->string('name', 120);
            $table->string('ticket_name', 60)->nullable();
            $table->text('description')->nullable();
            $table->string('kind', 20);
            $table->string('barcode', 32)->nullable()->unique();
            $table->decimal('base_price', 12, 2);
            $table->decimal('cost_price', 12, 2)->nullable();
            $table->foreignUlid('tax_rate_id')->constrained('tax_rates');
            $table->string('image_path')->nullable();
            $table->boolean('track_stock')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menu_item_outlet', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignUlid('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->foreignUlid('station_id')->nullable()->constrained('stations');
            $table->boolean('is_available')->default(true);
            $table->smallInteger('popular_sort')->nullable();
            $table->timestamps();
            $table->unique(['outlet_id', 'menu_item_id']);
        });

        Schema::create('menu_item_prices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->foreignUlid('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignUlid('outlet_id')->nullable()->constrained('outlets');
            $table->string('order_type', 20)->nullable();
            $table->decimal('price', 12, 2);
            $table->timestamps();
            $table->unique(['menu_item_id', 'outlet_id', 'order_type']);
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->string('name', 60);
            $table->string('selection', 10);
            $table->unsignedTinyInteger('min_select')->default(0);
            $table->unsignedTinyInteger('max_select')->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->foreignUlid('modifier_group_id')->constrained('modifier_groups');
            $table->string('name', 60);
            $table->decimal('price_delta', 12, 2)->default(0);
            $table->boolean('is_default')->default(false);
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menu_item_modifier_group', function (Blueprint $table) {
            $table->foreignUlid('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignUlid('modifier_group_id')->constrained('modifier_groups')->cascadeOnDelete();
            $table->smallInteger('sort')->default(0);
            $table->primary(['menu_item_id', 'modifier_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_modifier_group');
        Schema::dropIfExists('modifiers');
        Schema::dropIfExists('modifier_groups');
        Schema::dropIfExists('menu_item_prices');
        Schema::dropIfExists('menu_item_outlet');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_categories');
    }
};
