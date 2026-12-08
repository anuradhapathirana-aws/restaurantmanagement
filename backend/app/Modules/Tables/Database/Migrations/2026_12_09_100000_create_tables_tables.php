<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F6: the floor plan. Sections (Indoor, Terrace, Bar counter) hold tables (T1, P5, B2) with
 * their seats and style. dining_tables.status is the row locked for seat, merge, move and
 * release; "Reserved" is worked out from reservations (F8). order_tables is the history of
 * which order sat at which table: merge adds rows, move releases one and adds another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('floor_sections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('name', 60);
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['outlet_id', 'sort']);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->foreignUlid('floor_section_id')->constrained('floor_sections');
            $table->string('code', 10);
            $table->unsignedTinyInteger('seats');
            $table->string('shape', 10);
            $table->string('status', 15)->default('free');
            $table->smallInteger('pos_x')->nullable();
            $table->smallInteger('pos_y')->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['outlet_id', 'code']);
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('order_tables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('orders');
            $table->foreignUlid('dining_table_id')->constrained('dining_tables');
            $table->boolean('is_primary')->default(false);
            $table->timestamp('joined_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['dining_table_id', 'released_at']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tables');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('floor_sections');
    }
};
