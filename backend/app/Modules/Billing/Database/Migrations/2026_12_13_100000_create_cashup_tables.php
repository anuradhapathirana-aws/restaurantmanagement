<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F11 cash-up: the note-by-note count of a closed shift, the drawer's no-sales, and the frozen
 * X / Z report snapshots (database-plan §5.2). `shifts` already has its close columns (F1) and
 * the close approval's foreign key (F9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_cash_counts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->decimal('denomination', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('amount', 12, 2);

            $table->unique(['shift_id', 'denomination']);
        });

        Schema::create('cash_drawer_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('shift_id')->constrained('shifts');
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('user_id')->constrained('users');
            $table->string('kind', 20);
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['shift_id', 'kind']);
        });

        Schema::create('shift_reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('shift_id')->constrained('shifts');
            $table->char('kind', 1);
            $table->string('number', 20)->nullable()->unique();
            $table->json('data');
            $table->foreignUlid('printed_by')->constrained('users');
            $table->timestamp('printed_at');

            $table->index(['shift_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_reports');
        Schema::dropIfExists('cash_drawer_events');
        Schema::dropIfExists('shift_cash_counts');
    }
};
