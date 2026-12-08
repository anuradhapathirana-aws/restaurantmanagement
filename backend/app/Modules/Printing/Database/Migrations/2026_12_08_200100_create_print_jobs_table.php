<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F5: one row per thing sent to a printer (a ticket, later bills, receipts and reports).
 * Created after the database transaction commits; a queued job prints it, retries, and
 * keeps the failure and "COPY" history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('printer_id')->constrained('printers');
            $table->ulidMorphs('printable');
            $table->string('document', 20);
            $table->boolean('is_copy')->default(false);
            $table->unsignedTinyInteger('copies')->default(1);
            $table->string('status', 10);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->foreignUlid('requested_by')->nullable()->constrained('users');
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
