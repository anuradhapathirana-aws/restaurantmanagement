<?php

namespace App\Core\Outlets\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Models\OutletOrderType;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Outlets → Order types: switch a type on or off, or change its service charge.
 * A service charge change is a price change, so it is audited (CLAUDE.md, Audit);
 * the outlet's terminals are told to reload.
 */
final class UpdateOrderType
{
    public function __construct(private readonly BumpCatalogVersion $bumpVersion) {}

    /** @param array{is_enabled?: bool, service_charge_rate?: string, sort?: int} $data */
    public function handle(OutletOrderType $orderType, array $data, User $by): OutletOrderType
    {
        if (array_key_exists('service_charge_rate', $data)) {
            $data['service_charge_rate'] = (string) BigDecimal::of($data['service_charge_rate'])->toScale(2);
        }

        return DB::transaction(function () use ($orderType, $data, $by): OutletOrderType {
            $orderType->fill($data);
            $old = array_intersect_key($orderType->getOriginal(), $orderType->getDirty());
            $new = $orderType->getDirty();

            if ($new === []) {
                return $orderType;
            }

            $orderType->save();

            activity('outlets')->performedOn($orderType)->causedBy($by)->event('updated')
                ->withProperties(['order_type' => $orderType->order_type->value, 'old' => $old, 'new' => $new])
                ->log("{$orderType->order_type->getLabel()} changed");

            foreach ($this->bumpVersion->handle(CatalogKind::Settings, (string) $orderType->outlet_id) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }

            return $orderType;
        });
    }
}
