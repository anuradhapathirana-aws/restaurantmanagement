<?php

namespace App\Core\Models;

/** Changes waiting to be pushed to the client's own cloud node (Sync module, F25). */
class SyncOutbox extends CoreModel
{
    public const UPDATED_AT = null;

    protected $table = 'sync_outbox';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
