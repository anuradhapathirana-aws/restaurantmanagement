<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_order_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('order_type', 20);
            $table->boolean('is_enabled')->default(true);
            $table->decimal('service_charge_rate', 5, 2)->default(0);
            $table->smallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['outlet_id', 'order_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_order_types');
    }
};
