<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * F6: the line's ticket ("KOT-0038"), copied when it is sent. Moving part of a sent line to
 * another table copies the line with its ticket, so it still shows as sent there, and nothing
 * prints again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->string('ticket_number', 20)->nullable()->after('station_id');
        });

        // Lines sent before this column existed (F5).
        DB::table('order_lines')
            ->join('kitchen_ticket_lines', 'kitchen_ticket_lines.order_line_id', '=', 'order_lines.id')
            ->join('kitchen_tickets', 'kitchen_tickets.id', '=', 'kitchen_ticket_lines.kitchen_ticket_id')
            ->where('kitchen_tickets.kind', 'order')
            ->update(['order_lines.ticket_number' => DB::raw('kitchen_tickets.number')]);
    }

    public function down(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropColumn('ticket_number');
        });
    }
};
