<?php

namespace App\Modules\Menu\Actions;

use App\Core\Models\Printer;
use App\Models\User;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Models\Station;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Stations (F2 D8, F5): where food and drinks are made, the ticket each one
 * prints (KOT, BOT), its printer and whether it has a display. The terminals' menu carries the
 * stations, so a save publishes the menu.
 *
 * - The code and the ticket prefix are unique within the outlet.
 * - The ticket prefix is fixed once the station has tickets: its numbers (KOT-0038) keep it.
 * - The printer is an active printer of the same outlet, or none (tickets show only on the display).
 * - With Inventory on, its stock location (an active one, or none: the outlet's default).
 */
final class SaveStation
{
    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{outlet_id: string, code: string, name: string, ticket_prefix: string, ticket_title: string, printer_id?: string|null, stock_location_id?: string|null, has_display?: bool, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Station $station, array $data, User $by): Station
    {
        $station ??= new Station;
        $data['code'] = strtolower(trim($data['code']));
        $data['ticket_prefix'] = strtoupper(trim($data['ticket_prefix']));
        $data['ticket_title'] = strtoupper(trim($data['ticket_title']));
        $printerId = ($data['printer_id'] ?? null) ?: null;

        if (preg_match('/^[a-z][a-z0-9_]{1,19}$/', $data['code']) !== 1) {
            throw ValidationException::withMessages(['code' => 'Use 2 to 20 small letters, numbers or _, starting with a letter: kitchen, bar, pastry.']);
        }
        if (preg_match('/^[A-Z]{2,6}$/', $data['ticket_prefix']) !== 1) {
            throw ValidationException::withMessages(['ticket_prefix' => 'Use 2 to 6 capital letters: KOT, BOT.']);
        }
        if ($printerId !== null && ! Printer::query()->whereKey($printerId)->where('outlet_id', $data['outlet_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['printer_id' => 'Pick an active printer of this outlet.']);
        }
        // Inventory (F14): only on the form while the module is on; left out, it stays as it is.
        $setsLocation = array_key_exists('stock_location_id', $data);
        $locationId = ($data['stock_location_id'] ?? null) ?: null;
        if ($locationId !== null && $locationId !== $station->stock_location_id
            && ! StockLocation::query()->whereKey($locationId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['stock_location_id' => 'Choose an active stock location.']);
        }

        return DB::transaction(function () use ($station, $data, $printerId, $setsLocation, $locationId, $by): Station {
            $others = Station::withTrashed()->where('outlet_id', $data['outlet_id'])->whereKeyNot($station->getKey())->lockForUpdate()->get();
            if ($others->contains('code', $data['code'])) {
                throw ValidationException::withMessages(['code' => 'Another station of this outlet has this code.']);
            }
            if ($others->contains('ticket_prefix', $data['ticket_prefix'])) {
                throw ValidationException::withMessages(['ticket_prefix' => "Another station of this outlet prints {$data['ticket_prefix']} tickets."]);
            }
            if ($station->exists && ($station->ticket_prefix !== $data['ticket_prefix'] || $station->outlet_id !== $data['outlet_id'])
                && KitchenTicket::query()->where('station_id', $station->getKey())->exists()) {
                throw ValidationException::withMessages([
                    $station->outlet_id !== $data['outlet_id'] ? 'outlet_id' : 'ticket_prefix' => 'This station has sent tickets, so its outlet and ticket prefix stay. Add a new station instead.',
                ]);
            }

            $isNew = ! $station->exists;
            $station->fill([
                ...Arr::only($data, ['outlet_id', 'code', 'name', 'ticket_prefix', 'ticket_title']),
                'printer_id' => $printerId,
                'has_display' => (bool) ($data['has_display'] ?? true),
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            if ($setsLocation) {
                $station->stock_location_id = $locationId;
            }
            $old = array_intersect_key($station->getOriginal(), $station->getDirty());
            $station->save();

            activity('menu')->performedOn($station)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at']), 'new' => Arr::except($station->getChanges(), ['updated_at'])])
                ->log("Station {$station->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $station;
        });
    }
}
