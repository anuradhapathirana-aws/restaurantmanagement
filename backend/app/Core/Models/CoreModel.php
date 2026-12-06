<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for core rows that must never be soft-deleted: system state such as settings,
 * number sequences, idempotency keys, catalog versions and the sync outbox.
 * Master data and business records extend BaseModel instead.
 */
abstract class CoreModel extends Model
{
    use HasUlids;

    protected $guarded = ['id'];
}
