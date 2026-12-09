<?php

namespace App\Modules\Tables\Models;

use App\Core\Models\CoreModel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One table a reservation holds, with its hold window: from hold_hours before the booking time to
 * hold_hours after. released_at is set when the table goes to a walk-in, when the booking moves to
 * other tables, or when it ends (cancelled, no-show). The history stays.
 *
 * @property string $table_reservation_id
 * @property string $dining_table_id
 * @property CarbonInterface $hold_from
 * @property CarbonInterface $hold_until
 * @property CarbonInterface|null $released_at
 */
class ReservationTable extends CoreModel
{
    protected $table = 'reservation_tables';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hold_from' => 'datetime',
            'hold_until' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TableReservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(TableReservation::class, 'table_reservation_id');
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id')->withTrashed();
    }
}
