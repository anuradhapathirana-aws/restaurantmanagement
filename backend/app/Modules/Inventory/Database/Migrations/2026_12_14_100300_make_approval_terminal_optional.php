<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F14 D1: a manager approves a large stock adjustment or count with their PIN in the admin panel,
 * where there is no terminal and no shift. approvals.terminal_id becomes optional; POS approvals
 * (F9) still always carry their terminal, which Billing's Approvals::check compares.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approvals', function (Blueprint $table) {
            $table->foreignUlid('terminal_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('approvals', function (Blueprint $table) {
            $table->foreignUlid('terminal_id')->nullable(false)->change();
        });
    }
};
