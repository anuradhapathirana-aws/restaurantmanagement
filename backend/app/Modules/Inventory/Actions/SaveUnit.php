<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Units. The base units (g, ml, pcs) are seeded and only their name changes;
 * the admin adds others that convert to a base unit (kg = 1000 g, tot = 25 ml).
 */
final class SaveUnit
{
    /**
     * @param  array{code: string, name: string, dimension: string|UnitDimension, factor_to_base: string|int|float}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Unit $unit, array $data, User $by): Unit
    {
        $unit ??= new Unit;
        $code = trim($data['code']);

        return DB::transaction(function () use ($unit, $code, $data, $by): Unit {
            if (Unit::query()->where('code', $code)->whereKeyNot($unit->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another unit already has this code.']);
            }

            $isNew = ! $unit->exists;
            if ($unit->is_base) {
                $unit->fill(['name' => trim($data['name'])]);
            } else {
                $factor = BigDecimal::of((string) $data['factor_to_base']);
                if (! $factor->isPositive()) {
                    throw ValidationException::withMessages(['factor_to_base' => 'Enter how many base units make one of this unit.']);
                }
                $unit->fill([
                    'code' => $code,
                    'name' => trim($data['name']),
                    'dimension' => $data['dimension'] instanceof UnitDimension ? $data['dimension'] : UnitDimension::from($data['dimension']),
                    'factor_to_base' => (string) $factor,
                    'is_base' => false,
                ]);
            }
            $old = array_intersect_key($unit->getOriginal(), $unit->getDirty());
            $unit->save();
            Audit::saved($unit, $by, $isNew, $old, "Unit \"{$unit->code}\"");

            return $unit;
        });
    }
}
