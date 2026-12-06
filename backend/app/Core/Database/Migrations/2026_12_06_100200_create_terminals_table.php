<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->char('bill_prefix', 3)->unique();
            $table->string('ticket_prefix', 3)->unique();
            $table->foreignUlid('receipt_printer_id')->nullable()->constrained('printers');
            $table->boolean('has_cash_drawer')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedBigInteger('menu_version')->nullable();
            $table->unsignedBigInteger('settings_version')->nullable();
            $table->timestamp('refresh_requested_at')->nullable();
            $table->char('pairing_code_hash', 64)->nullable()->unique();
            $table->timestamp('pairing_code_expires_at')->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminals');
    }
};
