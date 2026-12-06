<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained();
            $table->string('name', 60);
            $table->string('connection', 10)->default('network');
            $table->string('host', 100);
            $table->unsignedSmallInteger('port')->nullable();
            $table->unsignedTinyInteger('paper_mm')->default(80);
            $table->string('purpose', 10);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
    }
};
