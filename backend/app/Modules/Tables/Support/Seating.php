<?php

namespace App\Modules\Tables\Support;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\OrderTable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The steps every floor-plan Action shares, inside its transaction: lock the tables (always in
 * id order, so two terminals never wait on each other), seat an order at tables, let them go.
 */
final class Seating
{
    public const NOT_FREE = 'Table %s is no longer free.';

    /**
     * Locks these tables of the outlet; an unknown, switched-off or other outlet's table is refused.
     *
     * @param  list<string>  $ids
     * @return Collection<int, DiningTable>
     */
    public static function lock(string $outletId, array $ids): Collection
    {
        $ids = array_values(array_unique($ids));
        sort($ids);
        $tables = DiningTable::query()->whereKey($ids)->where('outlet_id', $outletId)->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->get();

        if ($tables->count() !== count($ids)) {
            throw ValidationException::withMessages(['tables' => 'This table is no longer on the floor plan. Refresh and try again.']);
        }

        return $tables;
    }

    /** The order's tables now, in floor order (section, then table). @return Collection<int, DiningTable> */
    public static function tablesOf(Order $order): Collection
    {
        /** @var Collection<int, DiningTable> */
        return DiningTable::query()
            ->whereIn('dining_tables.id', OrderTable::query()->where('order_id', $order->getKey())->whereNull('released_at')->select('dining_table_id'))
            ->join('floor_sections', 'floor_sections.id', '=', 'dining_tables.floor_section_id')
            ->orderBy('floor_sections.sort')->orderBy('dining_tables.sort')->orderBy('dining_tables.code')
            ->select('dining_tables.*')->get();
    }

    /** The open order at this table, if any. */
    public static function orderAt(DiningTable $table): ?Order
    {
        $id = OrderTable::query()->where('dining_table_id', $table->getKey())->whereNull('released_at')->value('order_id');

        return $id === null ? null : Order::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** Refuses a table someone else has taken (reservations hold tables too, from F8). */
    public static function assertFree(DiningTable $table): void
    {
        if ($table->status !== TableStatus::Free) {
            throw ValidationException::withMessages(['tables' => sprintf(self::NOT_FREE, $table->code)]);
        }
    }

    /** Seats the order at a locked table. */
    public static function seat(Order $order, DiningTable $table, bool $primary = false): void
    {
        OrderTable::query()->create([
            'order_id' => $order->getKey(),
            'dining_table_id' => $table->getKey(),
            'is_primary' => $primary,
            'joined_at' => now(),
        ]);
        self::setStatus($table, self::statusFor($order));
    }

    /**
     * Lets the order's rows at these locked tables go, and frees the tables.
     *
     * @param  Collection<int, DiningTable>  $tables
     */
    public static function release(Order $order, Collection $tables): void
    {
        OrderTable::query()->where('order_id', $order->getKey())->whereIn('dining_table_id', $tables->modelKeys())
            ->whereNull('released_at')->update(['released_at' => now()]);
        foreach ($tables as $table) {
            self::setStatus($table, TableStatus::Free);
        }
    }

    /**
     * Writes the status straight to the row: the same table may be held by another model in this
     * transaction (a merge frees it, then seats it again), so a save() on a stale copy could skip it.
     */
    private static function setStatus(DiningTable $table, TableStatus $status): void
    {
        DiningTable::query()->whereKey($table->getKey())->update(['status' => $status, 'updated_at' => now()]);
        $table->setAttribute('status', $status)->syncOriginalAttribute('status');
    }

    /** Marks the order's first table (in floor order) as its main one. */
    public static function markPrimary(Order $order): void
    {
        $first = self::tablesOf($order)->first();
        OrderTable::query()->where('order_id', $order->getKey())->whereNull('released_at')
            ->update(['is_primary' => false]);
        if ($first !== null) {
            OrderTable::query()->where('order_id', $order->getKey())->whereNull('released_at')
                ->where('dining_table_id', $first->getKey())->update(['is_primary' => true]);
        }
    }

    public static function statusFor(Order $order): TableStatus
    {
        return $order->status === OrderStatus::BillPrinted ? TableStatus::BillPrinted : TableStatus::Occupied;
    }

    /** "T7 + T8" @param  Collection<int, DiningTable>  $tables */
    public static function codes(Collection $tables): string
    {
        return $tables->pluck('code')->implode(' + ');
    }

    /** Refuses an order the floor plan can't change. */
    public static function assertOpen(Order $order): void
    {
        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::BillPrinted], true)) {
            throw ValidationException::withMessages(['order' => 'This order is no longer open. Refresh and try again.']);
        }
    }
}
