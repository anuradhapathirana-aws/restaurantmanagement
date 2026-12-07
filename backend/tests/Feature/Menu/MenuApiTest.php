<?php

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Menu\Actions\SaveMenuItem;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class]);
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
});

it('gives the terminal the prototype menu: categories, Popular, stations, codes and options', function (): void {
    $menu = $this->getJson('api/menu')->assertOk()->json('data');

    expect(collect($menu['categories'])->pluck('name')->all())
        ->toBe(['Buffet', 'Sri Lankan', 'Western', 'Chinese', 'Desserts', 'Tea & coffee', 'Juices & mocktails', 'Beer & cocktails'])
        ->and($menu['items'])->toHaveCount(41)
        ->and(collect($menu['popular'])->map(fn (string $id): string => collect($menu['items'])->firstWhere('id', $id)['code'])->all())
        ->toBe(['101', '102', '104', '106', '205', '301', '401', '403', '601', '605', '701', '702']);

    $kottu = collect($menu['items'])->firstWhere('code', '101');
    $stations = collect($menu['stations'])->pluck('code', 'id');
    expect($kottu['name'])->toBe('Chicken Kottu')
        ->and($kottu['prices']['takeaway'])->toBe('1650.00')
        ->and($stations[$kottu['station_id']])->toBe('kitchen')
        ->and(collect($kottu['modifier_group_ids'])->map(fn (string $id): string => collect($menu['modifier_groups'])->firstWhere('id', $id)['name'])->all())->toBe(['Protein', 'Spice level']);

    $protein = collect($menu['modifier_groups'])->firstWhere('id', $kottu['modifier_group_ids'][0]);
    expect(collect($protein['options'])->map(fn (array $o): string => $o['name'].' '.$o['price_delta'])->all())
        ->toBe(['Chicken 0.00', 'Egg -150.00', 'Cheese & chicken 350.00', 'Vegetable -250.00'])
        ->and($protein['selection'])->toBe('single');

    $water = collect($menu['items'])->firstWhere('barcode', '4792024000105');
    expect($water['code'])->toBe('606')->and($water['kind'])->toBe('retail')->and($stations[$water['station_id']])->toBe('bar')
        ->and(collect($menu['items'])->firstWhere('code', '801')['station_id'])->toBeNull();
});

it('resolves prices: outlet and type, then type, then outlet, then the base price', function (): void {
    $kottu = MenuItem::query()->where('code', '101')->sole();
    $outlet = $this->terminal->outlet_id;
    $other = Outlet::factory()->create()->getKey();
    $price = fn (?string $o, ?OrderType $t, string $p) => MenuItemPrice::query()->create(['menu_item_id' => $kottu->id, 'outlet_id' => $o, 'order_type' => $t, 'price' => $p]);
    $price($outlet, OrderType::Delivery, '1900');
    $price(null, OrderType::Delivery, '1800');
    $price(null, OrderType::UberEats, '1850');
    $price($outlet, null, '1700');
    $price($other, OrderType::Takeaway, '9999');

    $prices = collect($this->getJson('api/menu')->json('data.items'))->firstWhere('code', '101')['prices'];

    expect($prices['delivery'])->toBe('1900.00')
        ->and($prices['ubereats'])->toBe('1850.00')
        ->and($prices['takeaway'])->toBe('1700.00')
        ->and($prices['dine_in'])->toBe('1700.00');
});

it('leaves out dishes not sold at this outlet, switched off, or in a switched-off category', function (): void {
    $by = User::factory()->create();
    MenuItemOutlet::query()->whereHas('menuItem', fn ($q) => $q->where('code', '102'))->delete();
    MenuItem::query()->where('code', '103')->update(['is_active' => false]);
    MenuItem::query()->where('code', '401')->sole()->category()->update(['is_active' => false]);

    $codes = collect($this->getJson('api/menu')->json('data.items'))->pluck('code');

    expect($codes)->not->toContain('102')->not->toContain('103')->not->toContain('401')->not->toContain('402')
        ->and($this->getJson('api/menu')->json('data.categories.*.name'))->not->toContain('Desserts');
});

it('answers 304 while the terminal has the current version, and records the version it holds', function (): void {
    $first = $this->getJson('api/menu')->assertOk();
    $etag = $first->headers->get('ETag');
    $version = $first->json('data.version');

    $this->getJson('api/menu', ['If-None-Match' => $etag])->assertStatus(304);
    expect($this->terminal->fresh()->menu_version)->toBe($version);

    $item = MenuItem::query()->where('code', '101')->sole();
    app(SaveMenuItem::class)->handle($item, [
        ...$item->only(['menu_category_id', 'code', 'name', 'kind', 'tax_rate_id']),
        'base_price' => '1700',
        'outlets' => [['outlet_id' => $this->terminal->outlet_id, 'station_id' => $item->outlets()->value('station_id')]],
    ], User::factory()->create());

    $fresh = $this->getJson('api/menu', ['If-None-Match' => $etag])->assertOk();
    expect($fresh->json('data.version'))->toBe($version + 1)
        ->and(collect($fresh->json('data.items'))->firstWhere('code', '101')['prices']['dine_in'])->toBe('1700.00');
});

it('builds the menu in a fixed number of queries, without lazy loading', function (): void {
    Model::preventLazyLoading();
    DB::enableQueryLog();

    $this->getJson('api/menu')->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});

it('needs a paired terminal', function (): void {
    app('auth')->forgetGuards();

    $this->getJson('api/menu')->assertUnauthorized();
});
