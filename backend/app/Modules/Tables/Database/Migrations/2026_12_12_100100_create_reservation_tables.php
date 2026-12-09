<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F8: table reservations (spec §8, database-plan §5.5, schema.dbml). A booking holds one or more
 * tables, each with its hold window (the time ± reservations.hold_hours), indexed for the clash
 * check. Its advance is an advances row (Billing). "Reserved" on the floor plan is worked out from
 * today's bookings, never stored on dining_tables. Also adds the foreign key F2 left for
 * orders.table_reservation_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_reservations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('number', 20)->unique();
            $table->string('status', 15);
            $table->string('guest_privacy', 12);
            $table->foreignUlid('customer_id')->nullable()->constrained('customers');
            $table->string('guest_name', 150)->nullable();
            $table->string('guest_phone', 30)->nullable();
            $table->string('label', 60)->nullable();
            $table->dateTime('reserved_for');
            $table->unsignedTinyInteger('guests');
            $table->string('note', 255)->nullable();
            $table->foreignUlid('booked_by')->constrained('users');
            $table->timestamp('seated_at')->nullable();
            $table->foreignUlid('seated_order_id')->nullable()->constrained('orders');
            $table->foreignUlid('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->foreignUlid('close_reason_id')->nullable()->constrained('reasons');
            $table->timestamps();

            $table->index(['outlet_id', 'reserved_for', 'status']);
        });

        Schema::create('reservation_tables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('table_reservation_id')->constrained('table_reservations')->cascadeOnDelete();
            $table->foreignUlid('dining_table_id')->constrained('dining_tables');
            $table->dateTime('hold_from');
            $table->dateTime('hold_until');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['dining_table_id', 'hold_from', 'hold_until']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('table_reservation_id')->references('id')->on('table_reservations');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['table_reservation_id']);
        });
        Schema::dropIfExists('reservation_tables');
        Schema::dropIfExists('table_reservations');
    }
};
