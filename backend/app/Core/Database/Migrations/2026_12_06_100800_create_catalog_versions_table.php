<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamp('changed_at')->nullable();

            $table->unique(['outlet_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_versions');
    }
};
