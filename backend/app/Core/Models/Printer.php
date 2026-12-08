<?php

namespace App\Core\Models;

use App\Core\Enums\PrinterConnection;
use App\Core\Enums\PrinterPurpose;
use Database\Factories\Core\PrinterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Printer extends BaseModel
{
    /** @use HasFactory<PrinterFactory> */
    use HasFactory;

    /** Same defaults as the migration, so a new model is right before it is reloaded. */
    protected $attributes = ['is_active' => true, 'connection' => 'network', 'paper_mm' => 80];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'connection' => PrinterConnection::class,
            'purpose' => PrinterPurpose::class,
            'port' => 'integer',
            'paper_mm' => 'integer',
            'is_active' => 'boolean',
            'last_error_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** What the printer chips show: the IP ("192.168.1.51"), or "USB" for a Windows printer (prototype COUNTER_PRINTER). */
    public function address(): string
    {
        // getAttribute: inside the model, $this->connection is Eloquent's database connection name.
        return $this->getAttribute('connection') === PrinterConnection::Network ? $this->host : 'USB';
    }

    protected static function newFactory(): PrinterFactory
    {
        return PrinterFactory::new();
    }
}
