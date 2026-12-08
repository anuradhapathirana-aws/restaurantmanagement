<?php

namespace App\Modules\Tables\Actions;

use App\Models\User;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Events\FloorChanged;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Tables → Floor sections (spec §6: Indoor, Terrace, Bar counter). The name is unique
 * within the outlet. A section with a busy table can't be switched off or moved to another outlet.
 */
final class SaveFloorSection
{
    public const BUSY = 'A table in this section has an open order. Change it once the order is paid.';

    /**
     * @param  array{outlet_id: string, name: string, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?FloorSection $section, array $data, User $by): FloorSection
    {
        $section ??= new FloorSection;
        $data['name'] = trim($data['name']);

        return DB::transaction(function () use ($section, $data, $by): FloorSection {
            $taken = FloorSection::withTrashed()->where('outlet_id', $data['outlet_id'])->whereKeyNot($section->getKey())
                ->where('name', $data['name'])->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['name' => 'This outlet already has a section with this name.']);
            }
            $active = (bool) ($data['is_active'] ?? true);
            if ($section->exists && (! $active || $section->outlet_id !== $data['outlet_id'])
                && DiningTable::query()->where('floor_section_id', $section->getKey())->where('status', '!=', TableStatus::Free)->exists()) {
                throw ValidationException::withMessages([! $active ? 'is_active' : 'outlet_id' => self::BUSY]);
            }
            if ($section->exists && $section->outlet_id !== $data['outlet_id']
                && DiningTable::query()->where('floor_section_id', $section->getKey())->exists()) {
                throw ValidationException::withMessages(['outlet_id' => 'This section has tables, so it stays in its outlet. Add a new section instead.']);
            }

            $isNew = ! $section->exists;
            $before = $isNew ? null : $section->outlet_id;
            $section->fill(['outlet_id' => $data['outlet_id'], 'name' => $data['name'], 'sort' => (int) ($data['sort'] ?? 0), 'is_active' => $active]);
            $old = array_intersect_key($section->getOriginal(), $section->getDirty());
            $section->save();

            activity('tables')->performedOn($section)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at']), 'new' => Arr::except($section->getChanges(), ['updated_at'])])
                ->log("Floor section {$section->name} ".($isNew ? 'added' : 'changed'));
            FloorChanged::dispatch($section->outlet_id);
            if ($before !== null && $before !== $section->outlet_id) {
                FloorChanged::dispatch($before);
            }

            return $section;
        });
    }
}
