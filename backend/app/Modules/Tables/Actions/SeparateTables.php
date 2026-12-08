<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Separate tables (Move items on a merged table, prototype unmerge): every item stays on the
 * first table; the others are free. "T8 free again. All items stay on T7."
 */
final class SeparateTables
{
    /** @return array{freed: string, kept: string} */
    public function handle(Order $order, Terminal $terminal, User $by): array
    {
        return DB::transaction(function () use ($order, $terminal, $by): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->sole();
            Seating::assertOpen($locked);
            $current = Seating::tablesOf($locked);
            if ($current->count() < 2) {
                throw ValidationException::withMessages(['order' => 'These tables are not merged.']);
            }

            $tables = Seating::lock($terminal->outlet_id, $current->modelKeys())->keyBy('id');
            /** @var DiningTable $kept */
            $kept = $current->first();
            $freed = $current->slice(1)->values();
            Seating::release($locked, $tables->only($freed->modelKeys())->values());
            Seating::markPrimary($locked);

            activity('tables')->performedOn($locked)->causedBy($by)->event('tables_separated')
                ->withProperties(['freed' => $freed->pluck('code')->all(), 'kept' => $kept->code, 'terminal' => $terminal->code])
                ->log("Tables separated: {$freed->pluck('code')->implode(', ')} free again, order {$locked->number} stays on {$kept->code}");
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['freed' => $freed->pluck('code')->implode(', '), 'kept' => $kept->code];
        });
    }
}
