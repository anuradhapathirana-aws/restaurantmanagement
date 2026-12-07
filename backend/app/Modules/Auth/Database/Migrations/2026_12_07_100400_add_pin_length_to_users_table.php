<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F1: how many digits each person's PIN has. The PIN pad checks the PIN when that many
 * digits are typed, so changing security.pin_length later doesn't lock out staff whose
 * PIN was set at the old length. Null (PINs set before this column): the setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('pin_length')->nullable()->after('pin_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pin_length');
        });
    }
};
