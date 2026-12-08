<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F5: kitchen and bar tickets (KOT-0038, BOT-0015). One ticket per station per Send; a void
 * prints a void ticket (F9). Append-only: tickets are never deleted (database-plan rule 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->foreignUlid('station_id')->constrained('stations');
            $table->foreignUlid('order_id')->constrained('orders');
            $table->string('number', 20);
            $table->string('kind', 10);
            $table->string('status', 15);
            $table->foreignUlid('sent_by')->constrained('users');
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->timestamp('sent_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->unsignedSmallInteger('reprint_count')->default(0);
            $table->timestamp('printed_offline_at')->nullable();
            $table->timestamps();

            $table->index(['station_id', 'status', 'sent_at']);
            $table->unique(['station_id', 'number']);
        });

        Schema::create('kitchen_ticket_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('kitchen_ticket_id')->constrained('kitchen_tickets')->cascadeOnDelete();
            $table->foreignUlid('order_line_id')->constrained('order_lines');
            $table->unsignedSmallInteger('quantity');
            $table->string('item_name', 120);
            $table->string('modifiers_text')->nullable();
            $table->string('note')->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_ticket_lines');
        Schema::dropIfExists('kitchen_tickets');
    }
};
