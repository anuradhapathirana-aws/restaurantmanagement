<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * F9: the reason chips of each dialog (admin-editable) and the manager approvals (append-only,
 * database-plan rule 7). Adds the foreign keys the earlier features left as plain ULIDs:
 * orders / order_lines *_approval_id (F2) and shifts.close_approval_id (F1), and the order
 * discount's reason (orders.discount_reason_id, new in F9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reasons', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('context', 20)->index();
            $table->string('label', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignUlid('updated_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('action', 20);
            // The order or line, by its terminal-made id: the row may not be on the server yet (F5 D2),
            // so this is a plain morph with no foreign key.
            $table->ulidMorphs('approvable');
            $table->foreignUlid('reason_id')->nullable()->constrained('reasons');
            $table->string('reason_text')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->json('details')->nullable();
            $table->foreignUlid('requested_by')->constrained('users');
            $table->foreignUlid('approved_by')->constrained('users');
            $table->foreignUlid('terminal_id')->constrained('terminals');
            $table->foreignUlid('shift_id')->nullable()->constrained('shifts');
            $table->timestamp('created_at')->nullable();

            $table->index('approved_by');
            $table->index(['shift_id', 'action']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('void_approval_id')->references('id')->on('approvals');
            $table->foreign('discount_approval_id')->references('id')->on('approvals');
            $table->foreignUlid('discount_reason_id')->nullable()->after('discount_approval_id')->constrained('reasons');
        });

        Schema::table('order_lines', function (Blueprint $table) {
            $table->foreign('void_approval_id')->references('id')->on('approvals');
            $table->foreign('discount_approval_id')->references('id')->on('approvals');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->foreign('close_approval_id')->references('id')->on('approvals');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropForeign(['close_approval_id']);
        });
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropForeign(['void_approval_id']);
            $table->dropForeign(['discount_approval_id']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['void_approval_id']);
            $table->dropForeign(['discount_approval_id']);
            $table->dropConstrainedForeignId('discount_reason_id');
        });
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('reasons');
    }
};
