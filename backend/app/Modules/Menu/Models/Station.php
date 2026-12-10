<?php

namespace App\Modules\Menu\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where an outlet's dishes are made: Kitchen (KOT), Bar (BOT). One ticket per station per Send (F5).
 *
 * @property string $outlet_id
 * @property string $code
 * @property string $name
 * @property string $ticket_prefix
 * @property string $ticket_title
 * @property string|null $printer_id null = no printer: tickets show only on the display
 * @property string|null $stock_location_id Inventory (F14): where what it sends takes stock from; null = the outlet's default
 * @property bool $has_display
 * @property int $sort
 * @property bool $is_active
 */
class Station extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'has_display' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Printer, $this> */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
