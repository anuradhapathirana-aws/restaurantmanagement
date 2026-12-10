<?php

namespace App\Models;

use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * A staff member. Admin and manager also sign in to the admin panel (email + password);
 * everyone on the POS signs in with their PIN (F1).
 *
 * @property string|null $short_name
 * @property string|null $photo_path
 * @property int|null $pin_length
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUlids, Notifiable, SoftDeletes;

    /**
     * Roles allowed into the Filament admin panel (/admin).
     * Cashiers, waiters, kitchen and bar staff use the POS app only.
     */
    public const ADMIN_PANEL_ROLES = ['admin', 'manager'];

    /**
     * The storekeeper (Inventory, F14) also signs in to the admin panel, while Inventory is on,
     * and sees only the Inventory group (inventory-plan §11).
     */
    public const STOREKEEPER = 'storekeeper';

    /**
     * Roles that sign in on a POS terminal, in the order a person with several roles is
     * shown by (spec §0.7). Reception needs the Rooms module. Kitchen and bar use /kds (F5).
     */
    public const POS_ROLES = ['manager', 'cashier', 'reception', 'waiter'];

    /** Role names as the sign-in screen shows them (prototype ROLE_LABEL). */
    public const ROLE_LABELS = [
        'admin' => 'Admin',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'waiter' => 'Waiter',
        'reception' => 'Receptionist',
        'kitchen' => 'Kitchen',
        'bar' => 'Bar',
        'storekeeper' => 'Storekeeper',
    ];

    /** Same default as the migration, so a new model is right before it is reloaded. */
    protected $attributes = ['is_active' => true];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'short_name',
        'email',
        'phone',
        'photo_path',
        'password',
        'pin',
        'is_active',
        'default_outlet_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pin',
        'pin_lookup',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'pin_length' => 'integer',
        ];
    }

    /**
     * Setting the PIN stores its bcrypt hash, its lookup HMAC and its length together. An already
     * hashed value (copied from another row) keeps the current lookup.
     *
     * @return Attribute<never, string|null>
     */
    protected function pin(): Attribute
    {
        return Attribute::set(function (?string $value): array {
            if ($value === null || $value === '') {
                return ['pin' => null, 'pin_lookup' => null, 'pin_length' => null];
            }

            if (Hash::isHashed($value)) {
                return ['pin' => $value];
            }

            return ['pin' => Hash::make($value), 'pin_lookup' => self::pinLookup($value), 'pin_length' => strlen($value)];
        });
    }

    /**
     * Keyed with the app key, so a copy of the database alone doesn't reveal PINs.
     * Used to find a clash (Admin → Staff) and, in F9, the manager behind an approval PIN.
     */
    public static function pinLookup(string $pin): string
    {
        return hash_hmac('sha256', $pin, (string) config('app.key'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->hasAnyRole(self::panelRoles());
    }

    /**
     * Roles that sign in to the admin panel (email + password): admin and manager, and the
     * storekeeper while Inventory is on.
     *
     * @return list<string>
     */
    public static function panelRoles(): array
    {
        return Modules::enabled('Inventory') ? [...self::ADMIN_PANEL_ROLES, self::STOREKEEPER] : self::ADMIN_PANEL_ROLES;
    }

    /**
     * A storekeeper with no admin or manager role: in the admin panel they see the Inventory
     * group only. Core screens check this; module screens check their own permissions.
     */
    public function isStorekeeperOnly(): bool
    {
        return $this->hasRole(self::STOREKEEPER) && ! $this->hasAnyRole(self::ADMIN_PANEL_ROLES);
    }

    /** The role the POS shows and works with: the first of POS_ROLES the person has. */
    public function posRole(): ?string
    {
        $names = $this->getRoleNames();

        foreach (self::POS_ROLES as $role) {
            if ($names->contains($role)) {
                return $role;
            }
        }

        return null;
    }

    /** "Nimali" for the rail and tiles; the first name when no short name is set. */
    public function shortName(): string
    {
        return $this->short_name ?: explode(' ', trim($this->name))[0];
    }

    /** @return BelongsToMany<Outlet, $this> */
    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class);
    }

    /** @return BelongsTo<Outlet, $this> */
    public function defaultOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'default_outlet_id');
    }
}
