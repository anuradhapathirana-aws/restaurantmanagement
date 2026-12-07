<?php

namespace Database\Seeders;

use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Modules\Menu\Actions\PublishMenuChange;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Enums\ModifierSelection;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The prototype's menu (CATS, MODS, ITEMS, BARCODES, POPULAR), as the starting menu of every
 * installation (decision D7); the client edits it in Admin → Menu. Runs once: a menu that
 * already has dishes is left alone.
 */
class MenuSeeder extends Seeder
{
    /** name, code digit, light colour, dark colour (prototype tokens --cat-*) */
    private const CATEGORIES = [
        'buf' => ['Buffet', '8', '#0E7C86', '#4FC3CC'],
        'sl' => ['Sri Lankan', '1', '#BF5F1A', '#E58C4C'],
        'west' => ['Western', '2', '#2E6CAD', '#6EA4DE'],
        'chi' => ['Chinese', '3', '#B3372D', '#E5736A'],
        'des' => ['Desserts', '4', '#9E4A7E', '#D38AB7'],
        'hot' => ['Tea & coffee', '5', '#76502F', '#C0956E'],
        'jui' => ['Juices & mocktails', '6', '#218656', '#4FC287'],
        'bar' => ['Beer & cocktails', '7', '#4F46B3', '#958FEF'],
    ];

    /** key => [name, selection, [[option, price change], …]] */
    private const GROUPS = [
        'spice' => ['Spice level', 'single', [['Mild', 0], ['Medium', 0], ['Hot', 0]]],
        'kottu_protein' => ['Protein', 'single', [['Chicken', 0], ['Egg', -150], ['Cheese & chicken', 350], ['Vegetable', -250]]],
        'extras' => ['Extras', 'multi', [['Papadam', 100], ['Boiled egg', 150], ['Extra curry', 250]]],
        'noodle_protein' => ['Protein', 'single', [['Chicken', 0], ['Seafood', 450], ['Vegetable', -200]]],
        'addons' => ['Add-ons', 'multi', [['Cheese', 250], ['Bacon', 400], ['Fried egg', 150]]],
        'side' => ['Side', 'single', [['Fries', 0], ['Salad', 0], ['Sweet potato fries', 300]]],
        'tea_style' => ['Style', 'single', [['Plain tea', 0], ['Milk tea', 0], ['Ginger tea', 50]]],
        'sugar' => ['Sugar', 'single', [['Normal', 0], ['Less sugar', 0], ['No sugar', 0]]],
        'size' => ['Size', 'single', [['Regular', 0], ['Large', 200]]],
        'milk' => ['Milk', 'single', [['Full cream', 0], ['Oat milk', 250]]],
        'ice' => ['Ice', 'single', [['Regular ice', 0], ['Less ice', 0], ['No ice', 0]]],
    ];

    private const OPTION_SETS = [
        'kottu' => ['kottu_protein', 'spice'],
        'rice' => ['spice', 'extras'],
        'noodles' => ['noodle_protein', 'spice'],
        'burger' => ['addons', 'side'],
        'tea' => ['tea_style', 'sugar'],
        'coffee' => ['size', 'milk'],
        'ice' => ['ice'],
        'spice' => ['spice'],
    ];

    /** prototype id, category, name, price, option set; codes follow in this order per category */
    private const ITEMS = [
        ['s1', 'sl', 'Chicken Kottu', 1650, 'kottu'], ['s2', 'sl', 'Rice & Curry, Chicken', 1450, 'rice'], ['s3', 'sl', 'Rice & Curry, Fish', 1550, 'rice'],
        ['s4', 'sl', 'Egg Hoppers (2)', 450, null], ['s5', 'sl', 'String Hoppers Set', 750, null], ['s6', 'sl', 'Devilled Chicken', 1850, 'spice'], ['s7', 'sl', 'Lamprais', 2100, null],
        ['w1', 'west', 'Chicken Burger', 1750, 'burger'], ['w2', 'west', 'Fish & Chips', 2400, null], ['w3', 'west', 'Spaghetti Carbonara', 1950, null], ['w4', 'west', 'Caesar Salad', 1450, null], ['w5', 'west', 'Club Sandwich', 1350, null], ['w6', 'west', 'Grilled Chicken & Mash', 2300, null],
        ['c1', 'chi', 'Mixed Fried Rice', 1700, 'spice'], ['c2', 'chi', 'Chicken Noodles', 1600, 'noodles'], ['c3', 'chi', 'Hot Butter Cuttlefish', 2200, null], ['c4', 'chi', 'Sweet & Sour Chicken', 1900, null], ['c5', 'chi', 'Chilli Paste Prawns', 2600, 'spice'],
        ['d1', 'des', 'Watalappan', 550, null], ['d2', 'des', 'Chocolate Lava Cake', 950, null], ['d3', 'des', 'Ice Cream (2 scoops)', 600, null], ['d4', 'des', 'Fruit Salad', 650, null],
        ['h1', 'hot', 'Ceylon Tea', 350, 'tea'], ['h2', 'hot', 'Cappuccino', 750, 'coffee'], ['h3', 'hot', 'Café Latte', 800, 'coffee'],
        ['j1', 'jui', 'Fresh Lime Juice', 550, 'ice'], ['j2', 'jui', 'King Coconut', 400, null], ['j3', 'jui', 'Mango Lassi', 800, null], ['j4', 'jui', 'Passion Fruit Mojito', 950, 'ice'], ['j5', 'jui', 'Iced Coffee', 850, 'ice'],
        ['j6', 'jui', 'Bottled water (500 ml)', 200, null], ['j7', 'jui', 'Cola can (330 ml)', 350, null], ['j8', 'jui', 'Fresh milk packet (180 ml)', 180, null],
        ['b1', 'bar', 'Lion Lager (625 ml)', 1200, null], ['b2', 'bar', 'Arrack Sour', 1800, 'ice'], ['b3', 'bar', 'Classic Mojito', 1900, 'ice'], ['b4', 'bar', 'House Red (glass)', 2200, null],
        ['f1', 'buf', 'Lunch buffet, adult', 3500, null], ['f2', 'buf', 'Lunch buffet, child', 1800, null], ['f3', 'buf', 'Dinner buffet, adult', 4500, null], ['f4', 'buf', 'Dinner buffet, child', 2200, null],
    ];

    private const BARCODES = ['j6' => '4792024000105', 'j7' => '4792024000211', 'j8' => '4796004520031'];

    private const POPULAR = ['s1', 'c1', 's6', 'w5', 'j1', 'j5', 'b1', 'b2', 'd1', 'd3', 's2', 's4'];

    private const BAR_CATEGORIES = ['hot', 'jui', 'bar'];

    public function run(PublishMenuChange $publish): void
    {
        if (MenuItem::withTrashed()->exists()) {
            return;
        }

        $outlet = Terminal::query()->where('code', 'POS-01')->first()->outlet ?? Outlet::query()->where('code', 'MAIN')->firstOrFail();

        DB::transaction(function () use ($outlet, $publish): void {
            $vat = TaxRate::query()->firstOrCreate(['name' => 'VAT 18%'], ['rate' => '18.00', 'is_default' => true]);
            $stations = $this->stations($outlet);

            $sort = 0;
            $categories = [];
            foreach (self::CATEGORIES as $key => [$name, $digit, $light, $dark]) {
                $categories[$key] = MenuCategory::query()->create([
                    'name' => $name, 'code_digit' => $digit, 'colour_light' => $light, 'colour_dark' => $dark, 'sort' => $sort++,
                ]);
            }

            $groups = [];
            foreach (self::GROUPS as $key => [$name, $selection, $options]) {
                $group = ModifierGroup::query()->create([
                    'name' => $name,
                    'selection' => ModifierSelection::from($selection),
                    'min_select' => $selection === 'single' ? 1 : 0,
                    'max_select' => $selection === 'single' ? 1 : null,
                ]);
                foreach ($options as $i => [$option, $delta]) {
                    Modifier::query()->create(['modifier_group_id' => $group->getKey(), 'name' => $option, 'price_delta' => $delta, 'sort' => $i]);
                }
                $groups[$key] = $group->getKey();
            }

            $popularInMenuOrder = array_values(array_filter(array_column(self::ITEMS, 0), fn (string $id): bool => in_array($id, self::POPULAR, true)));
            $count = [];
            foreach (self::ITEMS as [$id, $cat, $name, $price, $set]) {
                $count[$cat] = ($count[$cat] ?? 0) + 1;
                $code = (string) ((int) self::CATEGORIES[$cat][1] * 100 + $count[$cat]);
                $item = MenuItem::query()->create([
                    'menu_category_id' => $categories[$cat]->getKey(),
                    'code' => $code,
                    'name' => $name,
                    'kind' => $this->kind($id, $cat),
                    'barcode' => self::BARCODES[$id] ?? null,
                    'base_price' => $price,
                    'tax_rate_id' => $vat->getKey(),
                ]);
                if ($set !== null) {
                    $item->modifierGroups()->sync(collect(self::OPTION_SETS[$set])->mapWithKeys(fn (string $g, int $i): array => [$groups[$g] => ['sort' => $i]])->all());
                }
                // Popular shows in menu order, as the prototype lists it (inCat filters ITEMS).
                $popular = array_search($id, $popularInMenuOrder, true);
                MenuItemOutlet::query()->create([
                    'menu_item_id' => $item->getKey(),
                    'outlet_id' => $outlet->getKey(),
                    'station_id' => $cat === 'buf' ? null : $stations[in_array($cat, self::BAR_CATEGORIES, true) ? 'bar' : 'kitchen']->getKey(),
                    'popular_sort' => $popular === false ? null : $popular + 1,
                ]);
            }

            $publish->handle();
        });
    }

    /** @return array{kitchen: Station, bar: Station} */
    private function stations(Outlet $outlet): array
    {
        $printer = fn (string $name): ?string => Printer::query()->where('outlet_id', $outlet->getKey())->where('name', $name)->value('id')
            ?? Printer::query()->where('outlet_id', $outlet->getKey())->where('name', 'Counter printer')->value('id');

        return [
            'kitchen' => Station::query()->firstOrCreate(['outlet_id' => $outlet->getKey(), 'code' => 'kitchen'], [
                'name' => 'Kitchen', 'ticket_prefix' => 'KOT', 'ticket_title' => 'KITCHEN ORDER TICKET', 'printer_id' => $printer('Kitchen printer'), 'sort' => 0,
            ]),
            'bar' => Station::query()->firstOrCreate(['outlet_id' => $outlet->getKey(), 'code' => 'bar'], [
                'name' => 'Bar', 'ticket_prefix' => 'BOT', 'ticket_title' => 'BAR ORDER TICKET', 'printer_id' => $printer('Bar printer'), 'sort' => 1,
            ]),
        ];
    }

    private function kind(string $id, string $category): MenuItemKind
    {
        return match (true) {
            isset(self::BARCODES[$id]) => MenuItemKind::Retail,
            $category === 'buf' => MenuItemKind::BuffetCover,
            in_array($category, self::BAR_CATEGORIES, true) => MenuItemKind::Drink,
            default => MenuItemKind::Dish,
        };
    }
}
