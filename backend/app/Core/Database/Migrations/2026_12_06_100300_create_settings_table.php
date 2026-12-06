<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('scope', 10);
            $table->char('scope_ref', 26)->default('');
            $table->string('group', 40);
            $table->string('key', 60);
            $table->json('value');
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->string('origin', 5)->default('edge');
            $table->timestamps();

            $table->unique(['scope', 'scope_ref', 'group', 'key']);
            $table->index(['group', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
