<?php

namespace App\Modules\Inventory\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** One activitylog entry (log "inventory") for a saved master-data row, with what changed. */
final class Audit
{
    /** @param  array<string, mixed>  $old  the original values of the changed columns */
    public static function saved(Model $model, User $by, bool $isNew, array $old, string $what): void
    {
        $skip = ['updated_at', 'updated_by', 'created_at'];
        activity('inventory')->performedOn($model)->causedBy($by)->event($isNew ? 'created' : 'updated')
            ->withProperties(['old' => Arr::except($old, $skip), 'new' => Arr::except($model->getChanges() ?: $model->getAttributes(), $skip)])
            ->log($what.' '.($isNew ? 'added' : 'changed'));
    }

    /** One activitylog entry (log "inventory") for a step in a stock document's life: posted, sent, received, cancelled. */
    public static function document(Model $document, User $by, string $event, string $what): void
    {
        activity('inventory')->performedOn($document)->causedBy($by)->event($event)->log($what);
    }
}
