<?php

use App\Core\Models\Terminal;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/* An outlet's terminals: SettingsChanged, MenuChanged, table and ticket updates. */
Broadcast::channel('outlet.{outletId}', function ($terminal, string $outletId): bool {
    return $terminal instanceof Terminal && $terminal->is_active && $terminal->outlet_id === $outletId;
});
