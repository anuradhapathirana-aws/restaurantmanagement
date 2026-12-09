<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Modules\Billing\Enums\ShiftReportKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A printed X or Z report (spec §11): every figure on the paper, frozen as JSON, so a reprint
 * never changes (database-plan §5.2). Append-only. Only a Z report has a number (Z-0042).
 *
 * @property string $shift_id
 * @property ShiftReportKind $kind
 * @property string|null $number
 * @property array<string, mixed> $data ShiftReportPaper::for()
 * @property string $printed_by
 * @property CarbonInterface $printed_at
 * @property-read Shift $shift
 */
class ShiftReport extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => ShiftReportKind::class, 'data' => 'array', 'printed_at' => 'datetime'];
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
