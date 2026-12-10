<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockLocationKind;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Stock locations (MAIN-STORE, KITCHEN, BAR…). Codes are kept in capitals.
 * A location still holding stock can't be switched off: move or count it out first.
 */
final class SaveStockLocation
{
    /**
     * @param  array{code: string, name: string, kind: string|StockLocationKind, outlet_id?: string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?StockLocation $location, array $data, User $by): StockLocation
    {
        $location ??= new StockLocation;
        $code = strtoupper(trim($data['code']));
        $active = (bool) ($data['is_active'] ?? true);

        return DB::transaction(function () use ($location, $code, $active, $data, $by): StockLocation {
            if (StockLocation::withTrashed()->where('code', $code)->whereKeyNot($location->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another stock location already has this code.']);
            }
            if ($location->exists && $location->is_active && ! $active) {
                $holding = StockLevel::query()->where('stock_location_id', $location->getKey())->pluck('on_hand')
                    ->contains(fn (string $onHand): bool => ! BigDecimal::of($onHand)->isZero());
                if ($holding) {
                    throw ValidationException::withMessages(['is_active' => 'This location still holds stock. Transfer it or count it to zero first.']);
                }
            }

            $isNew = ! $location->exists;
            $location->fill([
                'code' => $code,
                'name' => trim($data['name']),
                'kind' => $data['kind'] instanceof StockLocationKind ? $data['kind'] : StockLocationKind::from($data['kind']),
                'outlet_id' => ($data['outlet_id'] ?? null) ?: null,
                'is_active' => $active,
            ]);
            $old = array_intersect_key($location->getOriginal(), $location->getDirty());
            $location->save();
            Audit::saved($location, $by, $isNew, $old, "Stock location {$location->code}");

            return $location;
        });
    }
}
