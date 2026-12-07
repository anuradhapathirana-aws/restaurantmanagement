<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F1: staff details for the sign-in screen and Admin → Staff.
 * - email becomes optional: only admin and manager sign in to the admin panel with it.
 * - pin_lookup: a keyed HMAC of the PIN, so Admin → Staff can refuse a PIN another
 *   staff member at the same outlet already uses (decision D6) without checking
 *   every bcrypt hash. Sign-in still checks the bcrypt `pin`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('short_name', 30)->nullable()->after('name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('photo_path')->nullable()->after('phone');
            $table->char('pin_lookup', 64)->nullable()->after('pin')->index();
            $table->foreignUlid('default_outlet_id')->nullable()->after('is_active')->constrained('outlets');
        });
    }

    /** email stays nullable: staff added without one would make the old NOT NULL fail. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_outlet_id');
            $table->dropIndex(['pin_lookup']);
            $table->dropColumn(['short_name', 'phone', 'photo_path', 'pin_lookup']);
        });
    }
};
