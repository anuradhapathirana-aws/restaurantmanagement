<?php

namespace App\Modules\Menu\Actions;

use App\Models\User;
use App\Modules\Menu\Models\TaxRate;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Settings → Tax rates. One rate is the default for new menu items. A rate change is a
 * price change, so it is logged. A rate in use can be switched off only for new items: dishes
 * keep their rate until they are edited.
 */
final class SaveTaxRate
{
    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{name: string, rate: string|int|float, is_default?: bool, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?TaxRate $taxRate, array $data, User $by): TaxRate
    {
        $taxRate ??= new TaxRate;
        try {
            $rate = BigDecimal::of((string) $data['rate']);
        } catch (MathException) {
            throw ValidationException::withMessages(['rate' => 'Enter a rate from 0 to 100.']);
        }
        if ($rate->isNegative() || $rate->isGreaterThan(100) || $rate->getScale() > 2) {
            throw ValidationException::withMessages(['rate' => 'Enter a rate from 0 to 100.']);
        }
        if (($data['is_default'] ?? false) && ! ($data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['is_active' => 'The default rate must be active.']);
        }

        return DB::transaction(function () use ($taxRate, $data, $rate, $by): TaxRate {
            $taxRate->fill([...Arr::only($data, ['name', 'is_default', 'is_active']), 'rate' => (string) $rate->toScale(2)]);
            $taxRate->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge']);
            $old = array_intersect_key($taxRate->getOriginal(), $taxRate->getDirty());
            $isNew = ! $taxRate->exists;
            $taxRate->save();

            if ($taxRate->is_default) {
                TaxRate::query()->whereKeyNot($taxRate->getKey())->where('is_default', true)->update(['is_default' => false]);
            }

            activity('menu')->performedOn($taxRate)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at', 'updated_by']), 'new' => Arr::only($taxRate->getChanges(), ['name', 'rate', 'is_default', 'is_active'])])
                ->log("Tax rate {$taxRate->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $taxRate;
        });
    }
}
