<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* F10: the terminal that asked for a bill or a receipt, which the paper names ("Cashier: Nimali, POS-01"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->foreignUlid('terminal_id')->nullable()->after('printer_id')->constrained('terminals');
        });
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terminal_id');
        });
    }
};
