<?php

namespace Database\Seeders;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Models\OutletOrderType;
use App\Modules\Menu\Actions\PublishMenuChange;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The prototype's buffet sessions (spec §4, F4 D1–D2): Lunch 12:00 to 15:30 on covers 801 / 802,
 * Dinner 19:00 to 22:30 on 803 / 804. Seeds each outlet that shows the Buffet tab, sells those
 * dishes and has no sessions yet (switched-off ones count), so a rerun never adds them twice.
 */
class BuffetSessionSeeder extends Seeder
{
    /** @var list<array{string, string, string, string, string}> name, starts, ends, adult code, child code */
    private const SESSIONS = [
        ['Lunch', '12:00', '15:30', '801', '802'],
        ['Dinner', '19:00', '22:30', '803', '804'],
    ];

    public function run(PublishMenuChange $publish): void
    {
        $items = MenuItem::query()->whereIn('code', ['801', '802', '803', '804'])->pluck('id', 'code');
        if ($items->count() < 4) {
            return;
        }

        $outlets = Outlet::query()
            ->whereIn('id', OutletOrderType::query()->where('order_type', OrderType::Buffet)->where('is_enabled', true)->select('outlet_id'))
            ->whereNotIn('id', BuffetSession::withTrashed()->select('outlet_id'))
            ->get()
            ->filter(fn (Outlet $o): bool => MenuItemOutlet::query()->where('outlet_id', $o->getKey())->whereIn('menu_item_id', $items->values())->count() === 4);

        if ($outlets->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($outlets, $items, $publish): void {
            foreach ($outlets as $outlet) {
                foreach (self::SESSIONS as $sort => [$name, $starts, $ends, $adult, $child]) {
                    $session = BuffetSession::query()->create([
                        'outlet_id' => $outlet->getKey(), 'name' => $name, 'starts_at' => $starts, 'ends_at' => $ends, 'sort' => $sort,
                    ]);
                    $session->rates()->create(['guest_kind' => GuestKind::Adult, 'menu_item_id' => $items[$adult]]);
                    $session->rates()->create(['guest_kind' => GuestKind::Child, 'menu_item_id' => $items[$child]]);
                }
            }

            $publish->handle();
        });
    }
}
