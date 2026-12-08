<?php

namespace App\Modules\Menu\Actions;

use App\Models\User;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Buffet sessions (spec §4, F4 D3). A session has hours and an adult and a child
 * cover dish; the dishes' prices are the buffet prices (D2), so a price change stays in Dishes
 * with its own log. Sessions of one outlet may not overlap: the POS picks the one running now.
 */
final class SaveBuffetSession
{
    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d(:00)?$/';

    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{outlet_id: string, name: string, starts_at: string, ends_at: string, sort?: int|string|null, is_active?: bool, adult_item_id: string, child_item_id: string}  $data
     *
     * @throws ValidationException
     */
    public function handle(?BuffetSession $session, array $data, User $by): BuffetSession
    {
        $session ??= new BuffetSession;
        $starts = $this->time($data['starts_at'], 'starts_at');
        $ends = $this->time($data['ends_at'], 'ends_at');

        if ($ends <= $starts) {
            throw ValidationException::withMessages(['ends_at' => 'The session must end after it starts.']);
        }

        $active = (bool) ($data['is_active'] ?? true);

        $covers = [
            GuestKind::Adult->value => $this->cover($data['adult_item_id'], $data['outlet_id'], 'adult_item_id'),
            GuestKind::Child->value => $this->cover($data['child_item_id'], $data['outlet_id'], 'child_item_id'),
        ];
        if ($data['adult_item_id'] === $data['child_item_id']) {
            throw ValidationException::withMessages(['child_item_id' => 'Pick a different dish for children.']);
        }

        return DB::transaction(function () use ($session, $data, $starts, $ends, $active, $covers, $by): BuffetSession {
            // Checked under lock, so two admins saving at once can't both pass.
            if ($active) {
                $this->refuseClash($session, $data['outlet_id'], $starts, $ends, $covers);
            }

            $isNew = ! $session->exists;
            $oldCovers = $isNew ? [] : $session->rates()->pluck('menu_item_id', 'guest_kind')->all();

            $session->fill([
                ...Arr::only($data, ['outlet_id', 'name']),
                'starts_at' => $starts,
                'ends_at' => $ends,
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => $active,
            ]);
            $session->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge']);
            $old = array_intersect_key($session->getOriginal(), $session->getDirty());
            $session->save();

            foreach ($covers as $kind => $item) {
                $session->rates()->updateOrCreate(['guest_kind' => $kind], ['menu_item_id' => $item->getKey()]);
            }

            $changedCovers = array_diff_assoc(array_map(fn (MenuItem $i): string => $i->getKey(), $covers), $oldCovers);
            activity('menu')->performedOn($session)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties([
                    'old' => Arr::except($old, ['updated_at', 'updated_by', 'origin']),
                    'new' => Arr::only($session->getChanges(), ['name', 'starts_at', 'ends_at', 'sort', 'is_active']),
                    'covers' => $changedCovers === [] ? null : array_intersect_key(array_map(fn (MenuItem $i): string => $i->code, $covers), $changedCovers),
                ])
                ->log("Buffet session {$session->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $session->load('rates');
        });
    }

    /** "12:00" or "12:00:00" → "12:00:00". */
    private function time(string $value, string $field): string
    {
        if (preg_match(self::TIME, $value) !== 1) {
            throw ValidationException::withMessages([$field => 'Enter a time as hours and minutes, e.g. 12:00.']);
        }

        return substr($value, 0, 5).':00';
    }

    /**
     * Another active session of the outlet may not share these hours (the POS picks the one
     * running now) or a cover dish (a cover card tells the POS which session it belongs to).
     *
     * @param  array<string, MenuItem>  $covers
     */
    private function refuseClash(BuffetSession $session, string $outletId, string $starts, string $ends, array $covers): void
    {
        $others = BuffetSession::query()->active()
            ->where('outlet_id', $outletId)
            ->when($session->exists, fn ($q) => $q->whereKeyNot($session->getKey()))
            ->with('rates')
            ->lockForUpdate()
            ->get();

        $overlap = $others->first(fn (BuffetSession $o): bool => $o->starts_at < $ends && $o->ends_at > $starts);
        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_at' => "These hours overlap {$overlap->name} ({$overlap->hours()})."]);
        }

        foreach ($covers as $kind => $item) {
            $user = $others->first(fn (BuffetSession $o): bool => $o->rates->contains('menu_item_id', $item->getKey()));
            if ($user !== null) {
                throw ValidationException::withMessages(["{$kind}_item_id" => "{$item->code} {$item->name} is already a cover of {$user->name}."]);
            }
        }
    }

    /** An active buffet-cover dish that this outlet sells. */
    private function cover(string $itemId, string $outletId, string $field): MenuItem
    {
        $item = MenuItem::query()->whereKey($itemId)->where('is_active', true)->where('kind', MenuItemKind::BuffetCover)->first();
        $sold = $item !== null && MenuItemOutlet::query()->where('menu_item_id', $itemId)->where('outlet_id', $outletId)->exists();

        if (! $sold) {
            throw ValidationException::withMessages([$field => 'Pick a buffet cover dish sold at this outlet.']);
        }

        return $item;
    }
}
