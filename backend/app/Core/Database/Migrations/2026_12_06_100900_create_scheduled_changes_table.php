<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_changes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->nullable()->constrained();
            $table->string('target_type', 60);
            $table->char('target_id', 26)->nullable();
            $table->json('payload');
            $table->timestamp('apply_at');
            $table->string('status', 10)->default('pending');
            $table->string('origin', 5)->default('edge');
            $table->foreignUlid('created_by')->constrained('users');
            $table->timestamp('applied_at')->nullable();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users');
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'apply_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_changes');
    }
};
