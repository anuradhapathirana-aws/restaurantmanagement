<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Actions\SendOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Tables\Actions\ReleaseTable;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\OrderTable;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TableSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, TableSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->staff = floorSignIn($this->terminal, 'cashier');
    $this->table = fn (string $code): DiningTable => DiningTable::query()->where('code', $code)->sole();
    $this->item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
});

/** @return array<string, string> */
function floorSignIn(Terminal $terminal, string $role): array
{
    $user = User::factory()->create(['pin' => '1234']);
    $user->assignRole($role);
    $user->outlets()->attach($terminal->outlet_id);

    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session')];
}

function floorPost(string $uri, array $body = [], ?array $headers = null): TestResponse
{
    return test()->postJson("api/{$uri}", $body, [...($headers ?? test()->staff), 'Idempotency-Key' => (string) Str::ulid()]);
}

/** Seats a table and returns its order id. */
function seatAt(string $code): string
{
    return floorPost('tables/'.(test()->table)($code)->id.'/seat')->assertCreated()->json('data.id');
}

/** Sends dishes (code => quantity) on a seated dine-in order. */
function sendOn(string $orderId, array $dishes): TestResponse
{
    return floorPost('orders/send', [
        'order_id' => $orderId,
        'order_type' => 'dine_in',
        'lines' => collect($dishes)->map(fn (int $qty, string $code): array => [
            'id' => (string) Str::ulid(), 'menu_item_id' => (test()->item)((string) $code), 'quantity' => $qty,
        ])->values()->all(),
    ]);
}

describe('the floor plan', function (): void {
    it('lists the sections and tables in floor order, each with its seats and style', function (): void {
        $sections = $this->getJson('api/tables', $this->staff)->assertOk()->json('data.sections');

        expect(collect($sections)->pluck('name')->all())->toBe(['Indoor', 'Terrace', 'Bar counter'])
            ->and(collect($sections[0]['tables'])->pluck('code')->all())->toBe(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8'])
            ->and($sections[0]['tables'][3])->toMatchArray(['code' => 'T4', 'seats' => 6, 'shape' => 'u_shape', 'status' => 'free', 'order' => null])
            ->and(collect($sections)->sum(fn (array $s): int => count($s['tables'])))->toBe(18);
    });

    it('shows a busy table\'s order: number, guests, total and the tables it is merged with', function (): void {
        $id = seatAt('T7');
        sendOn($id, ['104' => 2])->assertOk();
        seatAt('T8');
        floorPost('tables/merge', ['table_ids' => [($this->table)('T7')->id, ($this->table)('T8')->id]])->assertOk();

        $t7 = collect($this->getJson('api/tables', $this->staff)->json('data.sections.0.tables'))->firstWhere('code', 'T7');

        expect($t7['status'])->toBe('occupied')
            ->and($t7['order'])->toMatchArray(['id' => $id, 'number' => 'A-0119', 'guests' => 4, 'total' => Order::find($id)->total, 'tables' => ['T7', 'T8']]);
    });

    it('counts the tables in use on the sign-in screen', function (): void {
        seatAt('T1');
        seatAt('T7');
        seatAt('T8');
        floorPost('tables/merge', ['table_ids' => [($this->table)('T7')->id, ($this->table)('T8')->id]])->assertOk();

        $this->getJson('api/auth/staff')->assertOk()->assertJsonPath('data.tables_in_use', 3);
    });

    it('keeps a table taken once it joined a merge, even after its own order merged away', function (): void {
        seatAt('T7');
        seatAt('T8');
        floorPost('tables/merge', ['table_ids' => [($this->table)('T7')->id, ($this->table)('T8')->id]])->assertOk();

        expect(($this->table)('T8')->status)->toBe(TableStatus::Occupied);
        floorPost('tables/'.($this->table)('T8')->id.'/seat')->assertUnprocessable()->assertJsonPath('message', 'Table T8 is no longer free.');
    });
});

describe('seating a free table', function (): void {
    it('opens a numbered dine-in order there with the default guests, capped at the seats', function (): void {
        app(UpdateSetting::class)->handle('orders.default_guests', 4, SettingScope::Global, null, null);

        $t1 = floorPost('tables/'.($this->table)('T1')->id.'/seat')->assertCreated()->json('data');
        $t2 = floorPost('tables/'.($this->table)('T2')->id.'/seat')->assertCreated()->json('data');

        expect($t1)->toMatchArray(['number' => 'A-0119', 'order_type' => 'dine_in', 'status' => 'open', 'guests' => 2, 'label' => 'Table T1'])
            ->and($t2['guests'])->toBe(4)
            ->and(($this->table)('T1')->status)->toBe(TableStatus::Occupied)
            ->and(OrderTable::query()->where('order_id', $t1['id'])->sole()->is_primary)->toBeTrue()
            ->and(Activity::query()->where('event', 'table_seated')->count())->toBe(2);
    });

    it('refuses a table someone has just taken', function (): void {
        seatAt('T4');

        floorPost('tables/'.($this->table)('T4')->id.'/seat')->assertUnprocessable()->assertJsonPath('message', 'Table T4 is no longer free.');
        expect(Order::query()->count())->toBe(1);
    });

    it('is the only way a dine-in order starts with tables on', function (): void {
        floorPost('orders/send', ['order_id' => (string) Str::ulid(), 'order_type' => 'dine_in', 'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => ($this->item)('104'), 'quantity' => 1],
        ]])->assertUnprocessable()->assertJsonPath('message', SendOrder::NO_TABLE);
    });

    it('names the order and its tickets after the table', function (): void {
        $id = seatAt('T2');

        $sent = sendOn($id, ['104' => 1])->assertOk();

        expect($sent->json('data.order.label'))->toBe('Table T2')
            ->and($sent->json('data.tickets.0.label'))->toBe('Table T2');
    });
});

it('opens an order on any terminal with its lines, tickets and tables', function (): void {
    $id = seatAt('T2');
    sendOn($id, ['104' => 2, '602' => 1])->assertOk();

    $order = $this->getJson("api/orders/{$id}", $this->staff)->assertOk()->json('data');

    expect($order['tables'])->toBe([($this->table)('T2')->id])
        ->and(collect($order['lines'])->map(fn (array $l): array => [$l['code'], $l['quantity'], $l['ticket'], $l['status']])->all())->toBe([
            ['104', 2, 'KOT-0001', 'sent'],
            ['602', 1, 'BOT-0001', 'sent'],
        ])
        ->and($order['opened_at'])->not->toBeNull();
});

describe('Move table', function (): void {
    it('moves the order to a free table and frees the old one', function (): void {
        $id = seatAt('T2');

        floorPost("orders/{$id}/move-table", ['table_id' => ($this->table)('T4')->id])->assertOk()
            ->assertJsonPath('data.from', 'T2')->assertJsonPath('data.to', 'T4')->assertJsonPath('data.order.label', 'Table T4');

        expect(($this->table)('T2')->status)->toBe(TableStatus::Free)
            ->and(($this->table)('T4')->status)->toBe(TableStatus::Occupied)
            ->and(OrderTable::query()->where('order_id', $id)->count())->toBe(2)
            ->and(Activity::query()->where('event', 'table_moved')->sole()->description)->toBe('Order A-0119 moved from T2 to T4');
    });

    it('refuses a busy table', function (): void {
        $id = seatAt('T2');
        seatAt('T4');

        floorPost("orders/{$id}/move-table", ['table_id' => ($this->table)('T4')->id])->assertUnprocessable()
            ->assertJsonPath('message', 'Table T4 is no longer free.');
    });
});

describe('Merge tables', function (): void {
    it('joins the orders into the first occupied table tapped, adding up lines and guests', function (): void {
        $free = ($this->table)('T6');
        $t8 = seatAt('T8');
        sendOn($t8, ['602' => 1])->assertOk();
        $t7 = seatAt('T7');
        sendOn($t7, ['104' => 2])->assertOk();

        $merged = floorPost('tables/merge', ['table_ids' => [$free->id, ($this->table)('T8')->id, ($this->table)('T7')->id]])->assertOk()->json('data');

        $base = Order::find($t8);
        expect($merged)->toMatchArray(['id' => $t8, 'label' => 'Table T6 + T7 + T8', 'guests' => 4, 'total' => $base->total])
            ->and($base->lines()->count())->toBe(2)
            ->and(Order::find($t7)->status)->toBe(OrderStatus::Merged)
            ->and(Order::find($t7)->total)->toBe('0.00')
            ->and(OrderTable::query()->where('order_id', $t8)->whereNull('released_at')->count())->toBe(3)
            ->and(($this->table)('T6')->status)->toBe(TableStatus::Occupied)
            ->and(Activity::query()->where('event', 'tables_merged')->sole()->properties['merged_orders'])->toBe(['A-0120']);
    });

    it('seats a new order at free tables merged together', function (): void {
        $order = floorPost('tables/merge', ['table_ids' => [($this->table)('P1')->id, ($this->table)('P2')->id]])->assertOk()->json('data');

        expect($order['label'])->toBe('Table P1 + P2')->and($order['guests'])->toBe(2);
    });

    it('refuses a Send to an order that was merged away', function (): void {
        seatAt('T7');
        $t8 = seatAt('T8');
        floorPost('tables/merge', ['table_ids' => [($this->table)('T7')->id, ($this->table)('T8')->id]])->assertOk();

        sendOn($t8, ['104' => 1])->assertUnprocessable()->assertJsonPath('message', SendOrder::MERGED);
    });
});

describe('Move items', function (): void {
    it('moves part of a line to a free table, keeping its ticket; nothing is sent again', function (): void {
        $id = seatAt('T2');
        sendOn($id, ['104' => 2, '602' => 1])->assertOk();
        [$hoppers, $coconut] = OrderLine::query()->where('order_id', $id)->orderBy('position')->get()->all();
        $before = Order::find($id)->subtotal;

        $moved = floorPost("orders/{$id}/move-items", ['table_id' => ($this->table)('T4')->id, 'moves' => [
            ['line_id' => $hoppers->id, 'quantity' => 1], ['line_id' => $coconut->id, 'quantity' => 1],
        ]])->assertOk()->json('data');

        $dest = Order::find($moved['to_order']['id']);
        expect($moved)->toMatchArray(['count' => 2, 'from' => 'T2', 'to' => 'T4'])
            ->and($dest->lines()->orderBy('position')->get()->map(fn (OrderLine $l): array => [$l->item_code, $l->quantity, $l->ticket_number, $l->status])->all())->toBe([
                ['104', 1, 'KOT-0001', LineStatus::Sent], ['602', 1, 'BOT-0001', LineStatus::Sent],
            ])
            ->and($hoppers->fresh()->quantity)->toBe(1)
            ->and(bcadd(Order::find($id)->subtotal, $dest->subtotal, 2))->toBe($before)
            ->and(KitchenTicket::query()->count())->toBe(2);
    });

    it('closes an order left with nothing and frees its table', function (): void {
        $id = seatAt('T2');
        sendOn($id, ['104' => 1])->assertOk();
        $dest = seatAt('T4');
        $line = OrderLine::query()->where('order_id', $id)->sole();

        floorPost("orders/{$id}/move-items", ['table_id' => ($this->table)('T4')->id, 'moves' => [['line_id' => $line->id, 'quantity' => 1]]])->assertOk();

        expect(Order::find($id)->status)->toBe(OrderStatus::Closed)
            ->and(($this->table)('T2')->status)->toBe(TableStatus::Free)
            ->and($line->fresh()->order_id)->toBe($dest);
    });

    it('refuses more than the line has', function (): void {
        $id = seatAt('T2');
        sendOn($id, ['104' => 1])->assertOk();
        $line = OrderLine::query()->where('order_id', $id)->sole();

        floorPost("orders/{$id}/move-items", ['table_id' => ($this->table)('T4')->id, 'moves' => [['line_id' => $line->id, 'quantity' => 2]]])
            ->assertUnprocessable();
        expect(($this->table)('T4')->status)->toBe(TableStatus::Free);
    });
});

it('separates merged tables, keeping every item on the first', function (): void {
    $id = seatAt('T7');
    seatAt('T8');
    floorPost('tables/merge', ['table_ids' => [($this->table)('T7')->id, ($this->table)('T8')->id]])->assertOk();

    floorPost("orders/{$id}/separate-tables")->assertOk()->assertJsonPath('data', ['freed' => 'T8', 'kept' => 'T7']);

    expect(($this->table)('T8')->status)->toBe(TableStatus::Free)
        ->and(Order::find($id)->status)->toBe(OrderStatus::Open);
});

describe('releasing a table', function (): void {
    it('closes an order with nothing sent and frees the table', function (): void {
        $id = seatAt('T4');

        floorPost("orders/{$id}/release")->assertOk()->assertJsonPath('data.tables', 'T4');

        expect(Order::find($id)->status)->toBe(OrderStatus::Closed)
            ->and(($this->table)('T4')->status)->toBe(TableStatus::Free)
            ->and(OrderTable::query()->where('order_id', $id)->sole()->released_at)->not->toBeNull();
    });

    it('refuses once something was sent', function (): void {
        $id = seatAt('T4');
        sendOn($id, ['104' => 1])->assertOk();

        floorPost("orders/{$id}/release")->assertUnprocessable()->assertJsonPath('message', ReleaseTable::HAS_SENT);
    });
});

describe('access', function (): void {
    it('needs the right to send orders', function (): void {
        floorPost('tables/'.($this->table)('T1')->id.'/seat', [], floorSignIn($this->terminal, 'reception'))->assertForbidden();
    });

    it('lets a waiter seat tables', function (): void {
        floorPost('tables/'.($this->table)('T1')->id.'/seat', [], floorSignIn($this->terminal, 'waiter'))->assertCreated();
    });

    it('never touches another outlet\'s tables or orders', function (): void {
        $id = seatAt('T2');
        $other = Terminal::factory()->create(['outlet_id' => Outlet::factory()->create()->id]);
        Sanctum::actingAs($other);
        $staff = floorSignIn($other, 'cashier');

        floorPost('tables/'.($this->table)('T1')->id.'/seat', [], $staff)->assertNotFound();
        floorPost("orders/{$id}/release", [], $staff)->assertNotFound();
        $this->getJson("api/orders/{$id}", $staff)->assertNotFound();
        expect($this->getJson('api/tables', $staff)->json('data.sections'))->toBe([]);
    });
});
