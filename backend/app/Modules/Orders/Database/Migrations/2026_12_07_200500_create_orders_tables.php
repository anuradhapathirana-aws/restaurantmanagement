<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F2: orders (database-plan.md §5.6). Created now so RecalculateOrder has its shape; nothing
 * writes an order to the server before Send (F5) or Hold (F13): decision D5.
 * - Links to tables later features create are plain indexed ULIDs; each feature adds its
 *   foreign key: room_booking_room_id (F12), table_reservation_id (F8), buffet_session_id (F4),
 *   *_approval_id (F9). order_tables comes with F6.
 * - Money rows are never soft-deleted: an order is voided, a line is voided.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('phone_normalized', 20)->nullable()->unique();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('number', 20)->unique();
            $table->string('order_type', 20);
            $table->string('status', 15);
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('shift_id')->nullable()->constrained('shifts');
            $table->foreignUlid('opened_by')->constrained('users');

            $table->string('guest_privacy', 12)->default('anonymous');
            $table->foreignUlid('customer_id')->nullable()->constrained('customers');
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->text('delivery_address')->nullable();
            $table->dateTime('pickup_at')->nullable();
            $table->string('external_ref', 40)->nullable();
            $table->string('rider_note')->nullable();
            $table->ulid('room_booking_room_id')->nullable()->index();
            $table->ulid('table_reservation_id')->nullable()->index();
            $table->ulid('buffet_session_id')->nullable()->index();

            $table->unsignedTinyInteger('guests')->default(0);
            $table->unsignedTinyInteger('adults')->default(0);
            $table->unsignedTinyInteger('children')->default(0);
            $table->string('note')->nullable();

            $table->timestamp('held_at')->nullable();
            $table->timestamp('bill_printed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->ulid('void_approval_id')->nullable()->index();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('line_discount_total', 12, 2)->default(0);
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 12, 2)->nullable();
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->ulid('discount_approval_id')->nullable()->index();
            $table->decimal('service_rate', 5, 2)->default(0);
            $table->decimal('service_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('rounding_amount', 12, 2)->default(0);
            $table->decimal('advance_applied', 12, 2)->default(0);
            $table->decimal('balance_due', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['outlet_id', 'status']);
            $table->index(['shift_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('orders');
            $table->foreignUlid('menu_item_id')->constrained('menu_items');
            $table->smallInteger('position');
            $table->string('kind', 15)->default('item');
            $table->string('guest_kind', 10)->nullable();
            $table->char('item_code', 3);
            $table->string('item_name', 120);
            $table->foreignUlid('station_id')->nullable()->constrained('stations');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('modifiers_total', 12, 2)->default(0);
            $table->smallInteger('quantity');
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->decimal('cost_total', 12, 2)->nullable();
            $table->foreignUlid('tax_rate_id')->constrained('tax_rates');
            $table->decimal('tax_rate', 5, 2);
            $table->string('note')->nullable();
            $table->string('status', 10);
            $table->timestamp('sent_at')->nullable();
            $table->ulid('discount_approval_id')->nullable()->index();
            $table->timestamp('voided_at')->nullable();
            $table->ulid('void_approval_id')->nullable()->index();
            $table->foreignUlid('moved_from_order_id')->nullable()->constrained('orders');
            $table->foreignUlid('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });

        Schema::create('order_line_modifiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_line_id')->constrained('order_lines')->cascadeOnDelete();
            $table->foreignUlid('modifier_id')->constrained('modifiers');
            $table->string('group_name', 60);
            $table->string('name', 60);
            $table->decimal('price_delta', 12, 2);
            $table->unsignedTinyInteger('position')->default(0);
        });

        Schema::create('order_tax_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignUlid('tax_rate_id')->constrained('tax_rates');
            $table->decimal('rate', 5, 2);
            $table->decimal('taxable_amount', 12, 2);
            $table->decimal('tax_amount', 12, 2);
            $table->unique(['order_id', 'tax_rate_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tax_lines');
        Schema::dropIfExists('order_line_modifiers');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
