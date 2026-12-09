<?php

namespace App\Modules\Tables\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Outlet;
use App\Core\Settings\ResolvedSettings;
use App\Models\User;
use App\Modules\Billing\Contracts\HoldsAdvance;
use App\Modules\Billing\Models\Advance;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Support\Reservations;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A table booked for later with an advance (spec §8): RS-0012, the guest, the time, the party and
 * the tables it holds. Never deleted: it ends completed, cancelled or no-show, and every change is
 * in the activity log ("tables").
 *
 * @property string $outlet_id
 * @property string $number
 * @property ReservationStatus $status
 * @property GuestPrivacy $guest_privacy
 * @property string|null $customer_id
 * @property string|null $guest_name
 * @property string|null $guest_phone
 * @property string|null $label
 * @property CarbonInterface $reserved_for
 * @property int $guests
 * @property string|null $note
 * @property string $booked_by
 * @property CarbonInterface|null $seated_at
 * @property string|null $seated_order_id
 * @property string|null $closed_by
 * @property CarbonInterface|null $closed_at
 * @property string|null $close_reason_id
 * @property CarbonInterface $created_at
 * @property-read Collection<int, ReservationTable> $holds
 * @property-read Advance|null $advance
 * @property-read User $bookedBy
 */
class TableReservation extends CoreModel implements HoldsAdvance
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'guest_privacy' => GuestPrivacy::class,
            'reserved_for' => 'datetime',
            'guests' => 'integer',
            'seated_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** Every table row it has had; the held ones are those not released. @return HasMany<ReservationTable, $this> */
    public function holds(): HasMany
    {
        return $this->hasMany(ReservationTable::class);
    }

    /** @return MorphOne<Advance, $this> */
    public function advance(): MorphOne
    {
        return $this->morphOne(Advance::class, 'advanceable');
    }

    /** @return BelongsTo<User, $this> */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by')->withTrashed();
    }

    /** @return BelongsTo<Order, $this> */
    public function seatedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'seated_order_id');
    }

    /** The tables it holds now, in floor order. @return Collection<int, DiningTable> */
    public function heldTables(): Collection
    {
        return Reservations::tablesOf($this);
    }

    /** @return list<array{0: string, 1: string}> */
    public function advanceReceiptRows(): array
    {
        $at = $this->reserved_for->timezone((string) config('app.timezone'));
        $tables = $this->heldTables();

        return [
            ['Reservation', $this->number],
            ['Guest', (string) ($this->guest_name ?? $this->label ?? 'Guest')],
            ['Phone', (string) ($this->guest_phone ?? '')],
            ['Date', $at->format('D j M')],
            ['Time', $at->format('H:i')],
            ['Guests', (string) $this->guests],
            ['Table', $tables->isEmpty() ? 'To be assigned' : $tables->pluck('code')->implode(' + ')],
        ];
    }

    public function advanceReceiptNote(ResolvedSettings $settings): string
    {
        $hours = $settings->int('reservations.refund_cutoff_hours');

        return "The advance is deducted from your final bill. Cancel at least {$hours} hours before for a full refund.";
    }
}
