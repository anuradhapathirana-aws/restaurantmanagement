<?php

namespace App\Core\Filament\Resources\Outlets\Pages;

use App\Core\Enums\OrderType;
use App\Core\Filament\Resources\Outlets\OutletResource;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\OutletOrderType;
use App\Core\Outlets\Actions\SaveOutlet;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * The outlet and its order types on one form, saved together by "Save changes"
 * (SaveOutlet). Room service is left out while the Rooms module is off.
 */
class EditOutlet extends EditRecord
{
    protected static string $resource = OutletResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Outlet $outlet */
        $outlet = $this->getRecord();
        $roomsOn = app(Modules::class)->isEnabled('Rooms');

        $data['order_types'] = $outlet->orderTypes()
            ->orderBy('sort')
            ->get()
            ->reject(fn (OutletOrderType $row): bool => ! $roomsOn && $row->order_type === OrderType::RoomService)
            ->map(fn (OutletOrderType $row): array => [
                'id' => (string) $row->getKey(),
                'label' => $row->order_type->getLabel(),
                'is_enabled' => $row->is_enabled,
                'service_charge_rate' => $row->service_charge_rate,
                'sort' => $row->sort,
            ])
            ->values()
            ->all();

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Outlet $record */
        /** @var array<array-key, array{id: string, is_enabled: bool, service_charge_rate: string|int|float, sort: int|string}> $rows */
        $rows = $data['order_types'] ?? [];
        unset($data['order_types']);

        $orderTypes = array_values(array_map(fn (array $row): array => [
            'id' => (string) $row['id'],
            'is_enabled' => (bool) $row['is_enabled'],
            'service_charge_rate' => (string) $row['service_charge_rate'],
            'sort' => (int) $row['sort'],
        ], $rows));

        /** @var User $user */
        $user = auth()->user();

        return SaveOutlet::onPage(fn (): Outlet => app(SaveOutlet::class)->handle($record, $data, $user, $orderTypes));
    }
}
