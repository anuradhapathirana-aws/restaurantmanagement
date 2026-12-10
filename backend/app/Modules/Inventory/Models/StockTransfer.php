<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use App\Modules\Inventory\Enums\TransferStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stock moving between two locations (inventory-plan §5): requested → sent (transfer_out at the
 * source) → received (transfer_in at the target, and transfer_variance for any difference).
 * Never deleted: a request is cancelled.
 *
 * @property string $number
 * @property string $from_location_id
 * @property string $to_location_id
 * @property TransferStatus $status
 * @property string|null $note
 * @property string|null $requested_by
 * @property string|null $sent_by
 * @property Carbon|null $sent_at
 * @property string|null $received_by
 * @property Carbon|null $received_at
 * @property-read StockLocation $fromLocation
 * @property-read StockLocation $toLocation
 */
class StockTransfer extends CoreModel
{
    protected $attributes = ['status' => 'requested'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'from_location_id')->withTrashed();
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'to_location_id')->withTrashed();
    }

    /** @return HasMany<StockTransferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
