<?php

namespace App\Core\Outlets\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Models\Outlet;
use App\Core\Models\OutletOrderType;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Outlets: create or edit an outlet, and its order types in the same save.
 * A new outlet gets every order type. Each changed order type goes through
 * UpdateOrderType (audited: a service charge is a price). The outlet is part of each
 * terminal's config, so its terminals are told to reload. With Inventory on, its default stock
 * location (an active one) is where sales take stock when their station has none (F14).
 */
final class SaveOutlet
{
    public const BAD_LOCATION = 'Choose an active stock location.';

    /**
     * For the outlet form: a refusal shows under the field it is about (data.{field}).
     *
     * @param  Closure(): Outlet  $save
     *
     * @throws ValidationException
     */
    public static function onPage(Closure $save): Outlet
    {
        try {
            return $save();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])
                ->all());
        }
    }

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
        if (isset($data['default_stock_location_id']) && $data['default_stock_location_id'] !== $outlet->default_stock_location_id
            && ! DB::table('stock_locations')->where('id', $data['default_stock_location_id'])->where('is_active', true)->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['default_stock_location_id' => self::BAD_LOCATION]);
        }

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
