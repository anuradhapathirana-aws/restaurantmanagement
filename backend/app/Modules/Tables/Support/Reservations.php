<?php

namespace App\Modules\Tables\Support;

use App\Core\Settings\ResolvedSettings;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\ReservationTable;
use App\Modules\Tables\Models\TableReservation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Validation\ValidationException;

/**
 * The reservation rules the Actions and the floor plan share (spec §8, prototype resConflict and
 * applyResToTables):
 *
 * - A booking holds each of its tables from hold_hours before its time to hold_hours after.
 * - Another booking clashes when its time falls inside that hold ("Held 2 hours either side").
 *   Only booked reservations hold tables, as in the prototype.
 * - Today's booked reservations mark their free tables Reserved; nothing is stored on the table.
 */
final class Reservations
{
    public const CLASH = 'A selected table is already reserved around this time.';

    public const RESERVED = '%s is reserved. Seat the reservation first.';

    /** How long a booking holds its tables either side of its time. */
    public static function holdMinutes(ResolvedSettings $settings): int
    {
        return BigDecimal::of((string) $settings->get('reservations.hold_hours'))->multipliedBy(60)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * The tables among these that another booked reservation holds at this time.
     *
     * @param  list<string>  $tableIds
     * @return list<string>
     */
    public static function clashing(array $tableIds, CarbonInterface $at, ?string $exceptReservationId = null): array
    {
        /** @var list<string> */
        return self::activeHolds()
            ->whereIn('dining_table_id', $tableIds)
            ->where('hold_from', '<', $at)->where('hold_until', '>', $at)
            ->when($exceptReservationId !== null, fn (Builder $q) => $q->where('table_reservation_id', '!=', $exceptReservationId))
            ->pluck('dining_table_id')->unique()->values()->all();
    }

    /**
     * Today's booked reservation on each of these tables (the earliest one when a table has two):
     * the floor plan shows the table Reserved while nobody sits there.
     *
     * @param  list<string>  $tableIds
     * @return BaseCollection<string, TableReservation> keyed by dining table id
     */
    public static function today(array $tableIds): BaseCollection
    {
        $day = CarbonImmutable::now();
        /** @var Collection<int, ReservationTable> $holds */
        $holds = self::activeHolds()->whereIn('dining_table_id', $tableIds)
            ->whereHas('reservation', fn (Builder $q) => $q->whereBetween('reserved_for', [$day->startOfDay(), $day->endOfDay()]))
            ->with('reservation')->get();

        /** @var BaseCollection<string, TableReservation> */
        return $holds->sortBy(fn (ReservationTable $h): int => $h->reservation->reserved_for->getTimestamp())
            ->groupBy('dining_table_id')
            ->map(fn (Collection $rows): TableReservation => $rows->firstOrFail()->reservation);
    }

    /** Refuses an empty table a booking holds today ("P1 is reserved. Seat the reservation first."). */
    public static function assertNotReservedToday(DiningTable $table, string $message): void
    {
        if (self::today([$table->getKey()])->isNotEmpty()) {
            throw ValidationException::withMessages(['tables' => sprintf($message, $table->code)]);
        }
    }

    /** The tables the booking holds now, in floor order. @return Collection<int, DiningTable> */
    public static function tablesOf(TableReservation $reservation): Collection
    {
        /** @var Collection<int, DiningTable> */
        return DiningTable::query()
            ->whereIn('dining_tables.id', ReservationTable::query()->where('table_reservation_id', $reservation->getKey())->whereNull('released_at')->select('dining_table_id'))
            ->join('floor_sections', 'floor_sections.id', '=', 'dining_tables.floor_section_id')
            ->orderBy('floor_sections.sort')->orderBy('dining_tables.sort')->orderBy('dining_tables.code')
            ->select('dining_tables.*')->get();
    }

    /** Holds the booking's tables from (time - hold) to (time + hold). @param  Collection<int, DiningTable>  $tables */
    public static function hold(TableReservation $reservation, Collection $tables, int $holdMinutes): void
    {
        $at = CarbonImmutable::instance($reservation->reserved_for);
        foreach ($tables as $table) {
            ReservationTable::query()->create([
                'table_reservation_id' => $reservation->getKey(),
                'dining_table_id' => $table->getKey(),
                'hold_from' => $at->subMinutes($holdMinutes),
                'hold_until' => $at->addMinutes($holdMinutes),
            ]);
        }
    }

    /** Lets the booking's tables go (or only these ones). @param  list<string>|null  $tableIds */
    public static function release(TableReservation $reservation, ?array $tableIds = null): void
    {
        ReservationTable::query()->where('table_reservation_id', $reservation->getKey())->whereNull('released_at')
            ->when($tableIds !== null, fn (Builder $q) => $q->whereIn('dining_table_id', $tableIds))
            ->update(['released_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Locks a booking of this outlet that is still booked; anything else is refused.
     *
     * @throws ValidationException
     */
    public static function lockBooked(TableReservation $reservation, string $outletId): TableReservation
    {
        $locked = TableReservation::query()->whereKey($reservation->getKey())->where('outlet_id', $outletId)->lockForUpdate()->first();
        if ($locked === null || $locked->status !== ReservationStatus::Booked) {
            throw ValidationException::withMessages(['reservation' => 'This booking has changed. Refresh and try again.']);
        }

        return $locked;
    }

    /** Hold rows of booked reservations still holding their table. @return Builder<ReservationTable> */
    private static function activeHolds(): Builder
    {
        return ReservationTable::query()->whereNull('released_at')
            ->whereHas('reservation', fn (Builder $q) => $q->where('status', ReservationStatus::Booked));
    }
}
