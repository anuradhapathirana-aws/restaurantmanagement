<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F4: buffet sessions (Lunch 12:00–15:30, Dinner 19:00–22:30 in the seed). A session points at
 * its adult and child cover dishes (codes 801–804), whose prices are the buffet prices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffet_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->string('name', 30);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['outlet_id', 'is_active', 'sort']);
        });

        Schema::create('buffet_session_rates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('buffet_session_id')->constrained('buffet_sessions')->cascadeOnDelete();
            $table->string('guest_kind', 10);
            $table->foreignUlid('menu_item_id')->constrained('menu_items');
            $table->timestamps();

            $table->unique(['buffet_session_id', 'guest_kind']);
        });

        // database-plan §8: the order's link to its session, added by the feature that creates the table.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('buffet_session_id')->references('id')->on('buffet_sessions');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['buffet_session_id']);
        });
        Schema::dropIfExists('buffet_session_rates');
        Schema::dropIfExists('buffet_sessions');
    }
};
