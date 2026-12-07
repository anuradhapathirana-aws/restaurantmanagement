<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A cash drawer shift: one open shift per terminal, checked under lockForUpdate on the
 * terminal row (OpenShift). F1 writes the open fields; F11 closes it.
 * close_approval_id gets its foreign key when `approvals` exists (F9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained();
            $table->foreignUlid('terminal_id')->constrained();
            $table->string('status', 10);
            $table->foreignUlid('opened_by')->constrained('users');
            $table->timestamp('opened_at');
            $table->decimal('opening_float', 12, 2);
            $table->foreignUlid('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->ulid('close_approval_id')->nullable()->index();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['terminal_id', 'status']);
            $table->index('opened_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
