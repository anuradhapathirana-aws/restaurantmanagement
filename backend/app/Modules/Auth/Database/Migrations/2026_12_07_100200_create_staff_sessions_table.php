<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One row per PIN sign-in on a terminal (decision D2). The POS sends the secret in
 * X-Staff-Session beside its device token; only its SHA-256 hash is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('terminal_id')->constrained();
            $table->foreignUlid('user_id')->constrained();
            $table->char('token_hash', 64);
            $table->timestamp('started_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestamp('resumed_offline_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['terminal_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sessions');
    }
};
