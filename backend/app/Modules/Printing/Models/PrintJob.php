<?php

namespace App\Modules\Printing\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Printer;
use App\Models\User;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One thing sent to a printer: a kitchen ticket now, bills, receipts and reports later.
 * Created after the database transaction commits; PrintDocumentJob prints it. Kept as the
 * print history (failures, copies), never deleted.
 *
 * @property string $printer_id
 * @property string|null $terminal_id the terminal that asked for a bill or receipt (F10)
 * @property string $printable_type
 * @property string $printable_id
 * @property PrintDocument $document
 * @property bool $is_copy prints "COPY" (Reprint)
 * @property int $copies how many slips this job prints (kitchen.kot_copies)
 * @property PrintJobStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $requested_by
 * @property CarbonInterface|null $printed_at
 * @property CarbonInterface $created_at
 */
class PrintJob extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document' => PrintDocument::class,
            'status' => PrintJobStatus::class,
            'is_copy' => 'boolean',
            'copies' => 'integer',
            'attempts' => 'integer',
            'printed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Printer, $this> */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class)->withTrashed();
    }

    /** @return MorphTo<Model, $this> */
    public function printable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
