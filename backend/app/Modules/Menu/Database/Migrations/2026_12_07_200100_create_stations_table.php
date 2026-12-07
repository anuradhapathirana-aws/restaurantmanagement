<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F2: where an outlet's dishes are made (Kitchen, Bar). Each Send makes one ticket per
 * station (F5). stock_location_id gets its foreign key with Inventory (F14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained('outlets');
            $table->string('code', 20);
            $table->string('name', 60);
            $table->string('ticket_prefix', 6);
            $table->string('ticket_title', 60);
            $table->foreignUlid('printer_id')->nullable()->constrained('printers');
            $table->boolean('has_display')->default(true);
            $table->ulid('stock_location_id')->nullable()->index();
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['outlet_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stations');
    }
};
