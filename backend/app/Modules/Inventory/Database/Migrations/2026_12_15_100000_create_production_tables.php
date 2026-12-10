<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F15: production of prep items (inventory-plan §5, §7) and the void reasons' stock action (§6).
 * A production takes the ingredients of a prep item's recipe out of a location
 * (`production_out`) and puts the prep item in (`production_in`) at their cost ÷ the output.
 * `reasons.stock_action` (return|waste) says what a void with that reason does to the stock of a
 * sent line that is not a bought-in item; it stays empty for every other reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('stock_location_id')->constrained('stock_locations');
            $table->foreignUlid('recipe_id')->constrained('recipes');
            $table->decimal('batches', 10, 3);
            $table->decimal('output_qty', 14, 3);
            $table->string('status', 10);
            $table->string('note', 255)->nullable();
            $table->foreignUlid('created_by')->constrained('users');
            $table->foreignUlid('posted_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['stock_location_id', 'status']);
        });

        Schema::create('production_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('production_id')->constrained('productions')->cascadeOnDelete();
            $table->foreignUlid('stock_item_id')->constrained('stock_items');
            $table->string('direction', 3);
            $table->decimal('quantity', 14, 3);
            $table->timestamps();
        });

        Schema::table('reasons', function (Blueprint $table) {
            $table->string('stock_action', 10)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('reasons', function (Blueprint $table) {
            $table->dropColumn('stock_action');
        });
        Schema::dropIfExists('production_lines');
        Schema::dropIfExists('productions');
    }
};
