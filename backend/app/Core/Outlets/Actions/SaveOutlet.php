<?php

namespace App\Core\Outlets\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Models\Outlet;
use App\Core\Models\OutletOrderType;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Outlets: create or edit an outlet, and its order types in the same save.
 * A new outlet gets every order type. Each changed order type goes through
 * UpdateOrderType (audited: a service charge is a price). The outlet is part of each
 * terminal's config, so its terminals are told to reload.
 */
final class SaveOutlet
{
    public function __construct(
        private readonly AddOrderTypes $addOrderTypes,
        private readonly UpdateOrderType $updateOrderType,
        private readonly BumpCatalogVersion $bumpVersion,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{id: string, is_enabled: bool, service_charge_rate: string, sort: int}>  $orderTypes
     */
    public function handle(?Outlet $outlet, array $data, User $by, array $orderTypes = []): Outlet
    {
        $outlet ??= new Outlet;

        return DB::transaction(function () use ($outlet, $data, $by, $orderTypes): Outlet {
            $event = $outlet->exists ? 'updated' : 'created';
            $outlet->fill($data);
            $changes = $outlet->getDirty();
            $outlet->save();

            if ($event === 'created') {
                $this->addOrderTypes->handle($outlet);
            }

            if ($changes !== [] || $event === 'created') {
                activity('outlets')->performedOn($outlet)->causedBy($by)->event($event)
                    ->withProperties(['changes' => $changes])
                    ->log("Outlet {$outlet->code} {$event}");
            }

            $rows = OutletOrderType::query()
                ->where('outlet_id', $outlet->getKey())
                ->whereKey(array_column($orderTypes, 'id'))
                ->get()
                ->keyBy(fn (OutletOrderType $row): string => (string) $row->getKey());

            foreach ($orderTypes as $orderType) {
                $row = $rows->get($orderType['id']);
                if ($row !== null) {
                    $this->updateOrderType->handle($row, [
                        'is_enabled' => $orderType['is_enabled'],
                        'service_charge_rate' => $orderType['service_charge_rate'],
                        'sort' => $orderType['sort'],
                    ], $by);
                }
            }

            foreach ($this->bumpVersion->handle(CatalogKind::Settings, (string) $outlet->getKey()) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }

            return $outlet;
        });
    }
}
