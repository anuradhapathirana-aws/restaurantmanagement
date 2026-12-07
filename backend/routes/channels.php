<?php

use App\Core\Models\Terminal;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/* A staff user's own channel. Terminals have ULIDs too, so check the kind as well. */
Broadcast::channel('App.Models.User.{id}', function ($user, string $id): bool {
    return $user instanceof User && (string) $user->id === $id;
});

/* An outlet's terminals: SettingsChanged, MenuChanged, table and ticket updates. */
Broadcast::channel('outlet.{outletId}', function ($terminal, string $outletId): bool {
    return $terminal instanceof Terminal && $terminal->is_active && $terminal->outlet_id === $outletId;
});
