<?php

namespace App\Core\Models;

use App\Core\Enums\TerminalKind;
use Database\Factories\Core\TerminalFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\HasApiTokens;

/**
 * A device: POS-01, the front desk FD-01, a waiter tablet or a KDS screen.
 * It owns the Sanctum device token; staff sign in on it with their PIN (F1).
 * Sanctum needs the token's owner to be Authenticatable; a terminal has no password.
 */
class Terminal extends BaseModel implements AuthenticatableContract
{
    /** @use HasFactory<TerminalFactory> */
    use Authenticatable, HasApiTokens, HasFactory;

    /** Same defaults as the migration, so a new model is right before it is reloaded. */
    protected $attributes = ['is_active' => true, 'has_cash_drawer' => true];

    protected $hidden = ['pairing_code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => TerminalKind::class,
            'has_cash_drawer' => 'boolean',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'refresh_requested_at' => 'datetime',
            'pairing_code_expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'menu_version' => 'integer',
            'settings_version' => 'integer',
        ];
    }

    /**
     * The settings version this terminal now holds (Admin → Terminals shows "Up to date" or "Behind").
     * Written only when it changes, so a routine version check costs no write.
     */
    public function recordSettingsVersion(int $version): void
    {
        if ($this->settings_version !== $version) {
            $this->forceFill(['settings_version' => $version])->saveQuietly();
        }
    }

    /** The menu version this terminal now holds (GET /api/menu, F2). Written only when it changes. */
    public function recordMenuVersion(int $version): void
    {
        if ($this->menu_version !== $version) {
            $this->forceFill(['menu_version' => $version])->saveQuietly();
        }
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Printer, $this> */
    public function receiptPrinter(): BelongsTo
    {
        return $this->belongsTo(Printer::class, 'receipt_printer_id');
    }

    protected static function newFactory(): TerminalFactory
    {
        return TerminalFactory::new();
    }
}
