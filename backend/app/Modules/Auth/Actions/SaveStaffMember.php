<?php

namespace App\Modules\Auth\Actions;

use App\Core\Models\Outlet;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Auth\StaffSessionEnd;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Staff: add or edit a staff member (F1).
 * - Only an admin gives or edits the admin role (decision D7).
 * - The PIN has security.pin_length digits and no other active staff member at the same
 *   outlet may use it (decision D6), because the manager approval pad (F9) knows the
 *   manager by PIN alone.
 * - Switching someone off, or changing their PIN, role or outlets, ends their open POS
 *   sessions at once.
 * - "PIN taken" tells the admin that a PIN is in use, so those refusals are logged and
 *   limited per admin (PIN_CLASH_LIMIT per PIN_CLASH_MINUTES).
 * - Staff who never sign in to the admin panel get a random password they never use.
 */
final class SaveStaffMember
{
    public const PIN_TAKEN = 'Another staff member at this outlet uses that PIN. Choose another.';

    public const PIN_CLASH_LIMIT = 5;

    public const PIN_CLASH_MINUTES = 15;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly EndStaffSession $endSession,
    ) {}

    /**
     * @param  array{name: string, short_name?: ?string, email?: ?string, phone?: ?string, role: string, pin?: ?string, password?: ?string, outlet_ids?: list<string>, default_outlet_id?: ?string, photo_path?: ?string, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?User $user, array $data, User $by): User
    {
        $user ??= new User;
        $role = $data['role'];
        $outletIds = $data['outlet_ids'] ?? [];
        $pin = isset($data['pin']) && $data['pin'] !== '' ? (string) $data['pin'] : null;

        $this->checkRole($user, $role, $by);
        $this->checkPhotoPath($user, $data['photo_path'] ?? null);
        if ($pin !== null) {
            $this->checkPinLength($pin);
        }
        // Also when only the outlets change: the stored lookup stands in for the PIN.
        $lookup = $pin !== null ? User::pinLookup($pin) : $user->getAttribute('pin_lookup');

        $this->checkClashLimit($by);

        $saved = DB::transaction(function () use ($user, $data, $role, $outletIds, $pin, $lookup, $by): ?User {
            if (is_string($lookup) && ($data['is_active'] ?? true) && $this->pinTaken($user, $lookup, $outletIds)) {
                return null;
            }

            $wasActive = $user->exists && (bool) $user->getOriginal('is_active');
            $user->fill(Arr::only($data, ['name', 'short_name', 'email', 'phone', 'photo_path', 'is_active']));
            $user->default_outlet_id = in_array($data['default_outlet_id'] ?? null, $outletIds, true) ? $data['default_outlet_id'] : ($outletIds[0] ?? null);

            if ($pin !== null) {
                $user->pin = $pin;
            }
            if (filled($data['password'] ?? null)) {
                $user->password = (string) $data['password'];
            } elseif (! $user->exists) {
                $user->password = Str::password(40);
            }

            $event = $user->exists ? 'updated' : 'created';
            $changes = Arr::except($user->getDirty(), ['pin', 'pin_lookup', 'password']);
            $user->save();

            $oldRoles = $user->getRoleNames()->all();
            $user->syncRoles([$role]);
            $outletChanges = $user->outlets()->sync($outletIds);

            $outletsChanged = $outletChanges['attached'] !== [] || $outletChanges['detached'] !== [];
            $accessChanged = ! $user->is_active || $pin !== null || $oldRoles !== [$role] || $outletsChanged;
            if ($wasActive && $accessChanged) {
                $this->endSession->allOf($user, StaffSessionEnd::Admin, $by);
            }

            activity('staff')->performedOn($user)->causedBy($by)->event($event)
                ->withProperties([
                    'changes' => $changes,
                    'role' => $oldRoles === [$role] ? null : ['old' => $oldRoles, 'new' => $role],
                    'outlets_changed' => $outletsChanged,
                    'pin_changed' => $pin !== null,
                ])
                ->log("{$user->name} {$event}");

            return $user;
        });

        // Logged after the transaction, so the refusal's own rollback doesn't undo the log.
        if ($saved === null) {
            RateLimiter::hit('pin-clash:'.$by->getKey(), self::PIN_CLASH_MINUTES * 60);
            activity('staff')->causedBy($by)->event('pin-taken')
                ->withProperties(['staff' => $user->exists ? $user->getKey() : null])
                ->log('Refused a PIN another staff member uses');

            throw ValidationException::withMessages(['pin' => self::PIN_TAKEN]);
        }

        return $saved;
    }

    /** @throws ValidationException */
    private function checkRole(User $user, string $role, User $by): void
    {
        $touchesAdmin = $role === 'admin' || ($user->exists && $user->hasRole('admin'));
        if ($touchesAdmin && ! $by->hasRole('admin')) {
            throw ValidationException::withMessages(['role' => 'Only an admin can give or change the admin role.']);
        }
    }

    /**
     * The upload field hands back a path the browser can set: only the person's own photo
     * or a file in staff-photos/ may be saved, so a photo link can't serve another private file.
     *
     * @throws ValidationException
     */
    private function checkPhotoPath(User $user, ?string $path): void
    {
        if ($path === null || $path === '' || $path === $user->getOriginal('photo_path')) {
            return;
        }
        if (! preg_match('#^staff-photos/[A-Za-z0-9._-]+$#', $path) || str_contains($path, '..')) {
            throw ValidationException::withMessages(['photo_path' => 'Upload the photo again.']);
        }
    }

    /** @throws ValidationException */
    private function checkPinLength(string $pin): void
    {
        $length = $this->settings->for()->int('security.pin_length');
        if (! preg_match('/^\d{'.$length.'}$/', $pin)) {
            throw ValidationException::withMessages(['pin' => "The PIN must be {$length} digits."]);
        }
    }

    /** @throws ValidationException */
    private function checkClashLimit(User $by): void
    {
        $limitKey = 'pin-clash:'.$by->getKey();
        if (RateLimiter::tooManyAttempts($limitKey, self::PIN_CLASH_LIMIT)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($limitKey) / 60));
            throw ValidationException::withMessages([
                'pin' => 'Too many PINs already in use. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.',
            ]);
        }
    }

    /**
     * Runs inside the save's transaction: locking the outlets makes a second save for the
     * same outlets wait, so two people can't be given one PIN at the same moment.
     *
     * @param  list<string>  $outletIds
     */
    private function pinTaken(User $user, string $lookup, array $outletIds): bool
    {
        Outlet::query()->whereKey($outletIds)->orderBy('id')->lockForUpdate()->get();

        return User::query()
            ->where('pin_lookup', $lookup)
            ->where('is_active', true)
            ->when($user->exists, fn ($q) => $q->whereKeyNot($user->getKey()))
            ->whereHas('outlets', fn ($q) => $q->whereIn('outlets.id', $outletIds))
            ->exists();
    }
}
