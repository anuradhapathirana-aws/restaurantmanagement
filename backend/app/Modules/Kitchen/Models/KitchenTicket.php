<?php

namespace App\Modules\Kitchen\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One ticket per station per Send (KOT-0038 for the kitchen, BOT-0015 for the bar). Append-only:
 * never deleted; a void is a new ticket of kind void (F9).
 *
 * @property string $outlet_id
 * @property string $station_id
 * @property string $order_id
 * @property string $number
 * @property TicketKind $kind
 * @property TicketStatus $status
 * @property string $sent_by
 * @property string $terminal_id
 * @property CarbonInterface $sent_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $ready_at
 * @property CarbonInterface|null $served_at
 * @property int $reprint_count
 * @property CarbonInterface|null $printed_offline_at
 */
class KitchenTicket extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => TicketKind::class,
            'status' => TicketStatus::class,
            'sent_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'printed_offline_at' => 'datetime',
            'reprint_count' => 'integer',
        ];
    }

    /**
     * Oldest first; tickets of one Send in station order (kitchen before bar), as the POS lists them.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInSendOrder(Builder $query): Builder
    {
        return $query->orderBy('sent_at')
            ->orderBy(Station::withTrashed()->select('sort')->whereColumn('stations.id', 'kitchen_tickets.station_id'))
            ->orderBy('number');
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class)->withTrashed();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return HasMany<KitchenTicketLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(KitchenTicketLine::class)->orderBy('position');
    }
}
