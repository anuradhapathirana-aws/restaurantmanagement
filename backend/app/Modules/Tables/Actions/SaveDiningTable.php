<?php

namespace App\Modules\Tables\Actions;

use App\Models\User;
use App\Modules\Tables\Enums\TableShape;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Events\FloorChanged;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Tables → Tables (spec §6): a table's code (T1, P5), section, seats and style. The code is
 * unique within the outlet. A table with an open order can't be switched off or moved to another
 * outlet.
 */
final class SaveDiningTable
{
    public const BUSY = 'This table has an open order. Change it once the order is paid.';

    public const MAX_SEATS = 30;

    /**
     * @param  array{floor_section_id: string, code: string, seats: int|string, shape: string|TableShape, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?DiningTable $table, array $data, User $by): DiningTable
    {
        $table ??= new DiningTable;
        $code = strtoupper(trim($data['code']));
        $seats = (int) $data['seats'];
        $shape = $data['shape'] instanceof TableShape ? $data['shape'] : TableShape::tryFrom((string) $data['shape']);

        if (preg_match('/^[A-Z0-9][A-Z0-9-]{0,9}$/', $code) !== 1) {
            throw ValidationException::withMessages(['code' => 'Use up to 10 letters or numbers: T1, P5, B2.']);
        }
        if ($seats < 1 || $seats > self::MAX_SEATS) {
            throw ValidationException::withMessages(['seats' => 'Enter 1 to '.self::MAX_SEATS.' seats.']);
        }
        if ($shape === null) {
            throw ValidationException::withMessages(['shape' => 'Pick the table style.']);
        }
        $section = FloorSection::query()->whereKey($data['floor_section_id'])->first();
        if ($section === null) {
            throw ValidationException::withMessages(['floor_section_id' => 'Pick a section.']);
        }

        return DB::transaction(function () use ($table, $data, $code, $seats, $shape, $section, $by): DiningTable {
            if ($table->exists) {
                $table = DiningTable::query()->whereKey($table->getKey())->lockForUpdate()->sole();
            }
            $taken = DiningTable::withTrashed()->where('outlet_id', $section->outlet_id)->whereKeyNot($table->getKey())
                ->where('code', $code)->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['code' => "This outlet already has a table {$code}."]);
            }
            $active = (bool) ($data['is_active'] ?? true);
            if ($table->exists && $table->status !== TableStatus::Free && (! $active || $table->outlet_id !== $section->outlet_id)) {
                throw ValidationException::withMessages([! $active ? 'is_active' : 'floor_section_id' => self::BUSY]);
            }

            $isNew = ! $table->exists;
            $before = $isNew ? null : $table->outlet_id;
            $table->fill([
                'outlet_id' => $section->outlet_id,
                'floor_section_id' => $section->getKey(),
                'code' => $code,
                'seats' => $seats,
                'shape' => $shape,
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => $active,
            ]);
            $old = array_intersect_key($table->getOriginal(), $table->getDirty());
            $table->save();

            activity('tables')->performedOn($table)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at']), 'new' => Arr::except($table->getChanges(), ['updated_at'])])
                ->log("Table {$table->code} ".($isNew ? 'added' : 'changed'));
            FloorChanged::dispatch($table->outlet_id);
            if ($before !== null && $before !== $table->outlet_id) {
                FloorChanged::dispatch($before);
            }

            return $table;
        });
    }
}
