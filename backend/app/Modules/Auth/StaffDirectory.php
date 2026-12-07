<?php

namespace App\Modules\Auth;

use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;

/**
 * Who may sign in on a terminal: active staff with a PIN, a POS role and access to the
 * terminal's outlet. The receptionist needs the Rooms module (spec §0.8).
 */
final class StaffDirectory
{
    public function __construct(private readonly Modules $modules) {}

    /** @return list<string> */
    public function posRoles(): array
    {
        return array_values(array_filter(
            User::POS_ROLES,
            fn (string $role): bool => $role !== 'reception' || $this->modules->isEnabled('Rooms'),
        ));
    }

    /** @return Builder<User> */
    public function forTerminal(Terminal $terminal): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('pin')
            ->whereHas('outlets', fn (Builder $q): Builder => $q->whereKey($terminal->outlet_id))
            ->whereHas('roles', fn (Builder $q): Builder => $q->whereIn('name', $this->posRoles()));
    }

    /**
     * A relative signed link to the person's photo, the same all day so the browser keeps
     * it cached. Photos are on the private disk: only a terminal that got the link sees them.
     */
    public static function photoUrl(User $user): ?string
    {
        if ($user->photo_path === null) {
            return null;
        }

        return URL::temporarySignedRoute(
            'auth.staff.photo',
            today()->addDays(2),
            ['user' => $user->getKey(), 'v' => substr(hash('sha256', $user->photo_path), 0, 8)],
            absolute: false,
        );
    }
}
