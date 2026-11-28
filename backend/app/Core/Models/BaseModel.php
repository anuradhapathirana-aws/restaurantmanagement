<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base for all POS domain models.
 *
 * - ULID primary keys: safe to create records on any terminal/server and
 *   later sync to the client's own cloud node without ID clashes.
 * - Soft deletes: records are never hard-deleted so sync and audit stay intact.
 *
 * Migrations for these models must use:
 *   $table->ulid('id')->primary();
 *   $table->foreignUlid('xxx_id')->constrained();
 *   $table->timestamps();
 *   $table->softDeletes();
 */
abstract class BaseModel extends Model
{
    use HasUlids, SoftDeletes;

    protected $guarded = ['id'];
}
