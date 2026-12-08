<?php

use App\Core\Enums\OrderType;
use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Actions\SendOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Events\PrintFailed;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Renderers\KitchenTicketRenderer;
use App\Modules\Printing\Transport\PrinterTransport;
use Database\Seeders\BuffetSessionSeeder;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, BuffetSessionSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->staff = fn (string $role = 'cashier'): array => sendSignIn($this->terminal, $role);
    $this->item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
    $this->option = fn (string $code, string $name): string => Modifier::query()
        ->whereIn('modifier_group_id', MenuItem::query()->where('code', $code)->sole()->modifierGroups()->pluck('modifier_groups.id'))
        ->where('name', $name)->value('id');
});

/** @return array<string, string> a signed-in person's headers, with a fresh Idempotency-Key */
function sendSignIn(Terminal $terminal, string $role): array
{
    $user = User::factory()->create(['pin' => '1234', 'name' => 'Nimali Perera', 'short_name' => 'Nimali']);
    $user->assignRole($role);
    $user->outlets()->attach($terminal->outlet_id);

    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session')];
}

/** @return array<string, mixed> */
function sendLine(string $itemId, int $quantity = 1, array $more = []): array
{
    return ['id' => (string) Str::ulid(), 'menu_item_id' => $itemId, 'quantity' => $quantity, ...$more];
}

/** A Send of a takeaway order for Nimal: 2 Chicken Kottu (Chicken, Hot, "no onions"), Egg Hoppers, King Coconut. */
function kottuOrder(array $more = []): array
{
    return [
        'order_id' => (string) Str::ulid(),
        'order_type' => 'takeaway',
        'guest' => ['customer_name' => 'Nimal'],
        'note' => 'Pack separately',
        'lines' => [
            sendLine((test()->item)('101'), 2, ['modifier_ids' => [(test()->option)('101', 'Chicken'), (test()->option)('101', 'Hot')], 'note' => 'no onions']),
            sendLine((test()->item)('104')),
            sendLine((test()->item)('602')),
        ],
        ...$more,
    ];
}

function send(array $body, array $headers): TestResponse
{
    return test()->postJson('api/orders/send', $body, [...$headers, 'Idempotency-Key' => (string) Str::ulid()]);
}

describe('the first Send', function (): void {
    it('numbers the order and makes one ticket per station, each in its own sequence', function (): void {
        $body = kottuOrder();

        $response = send($body, ($this->staff)())->assertOk();

        $order = Order::query()->sole();
        expect($order->only(['number', 'status', 'order_type', 'customer_name', 'note', 'terminal_id']))->toEqual([
            'number' => 'A-0119', 'status' => OrderStatus::Open, 'order_type' => OrderType::Takeaway,
            'customer_name' => 'Nimal', 'note' => 'Pack separately', 'terminal_id' => $this->terminal->id,
        ])
            ->and($order->id)->toBe($body['order_id'])
            ->and($response->json('data.order'))->toMatchArray(['number' => 'A-0119', 'label' => 'Takeaway Nimal', 'subtotal' => '4150.00', 'total' => $order->total])
            ->and(collect($response->json('data.lines'))->pluck('ticket', 'id')->all())->toBe([
                $body['lines'][0]['id'] => 'KOT-0001', $body['lines'][1]['id'] => 'KOT-0001', $body['lines'][2]['id'] => 'BOT-0001',
            ])
            ->and(OrderLine::query()->pluck('status')->unique()->all())->toBe([LineStatus::Sent]);
    });

    it('gives View tickets the paper of each ticket', function (): void {
        $tickets = send(kottuOrder(), ($this->staff)())->json('data.tickets');

        expect($tickets[0])->toMatchArray([
            'number' => 'KOT-0001', 'title' => 'KITCHEN ORDER TICKET', 'is_void' => false, 'is_copy' => false,
            'label' => 'Takeaway Nimal', 'type_label' => 'Takeaway', 'order_number' => 'A-0119', 'terminal' => 'POS-01', 'staff' => 'Nimali',
            'lines' => [
                ['quantity' => 2, 'name' => 'Chicken Kottu', 'options' => ['Chicken', 'Hot'], 'note' => 'no onions'],
                ['quantity' => 1, 'name' => 'Egg Hoppers (2)', 'options' => [], 'note' => null],
            ],
            'order_note' => 'Pack separately', 'item_count' => 3,
            'printer' => ['name' => 'Kitchen printer', 'address' => '192.168.1.51'],
        ])->and($tickets[1])->toMatchArray(['number' => 'BOT-0001', 'title' => 'BAR ORDER TICKET', 'item_count' => 1]);
    });

    it('prices every line from the server\'s menu for the order type, never from the terminal', function (): void {
        MenuItemPrice::query()->create(['menu_item_id' => ($this->item)('101'), 'order_type' => OrderType::Takeaway, 'price' => '1700.00']);
        $body = kottuOrder();
        $body['lines'][0]['unit_price'] = '1.00';
        $body['lines'][0]['modifier_ids'] = [($this->option)('101', 'Cheese & chicken'), ($this->option)('101', 'Hot')];

        send($body, ($this->staff)())->assertOk();

        expect(OrderLine::query()->find($body['lines'][0]['id'])->only(['unit_price', 'modifiers_total', 'line_total']))
            ->toBe(['unit_price' => '1700.00', 'modifiers_total' => '350.00', 'line_total' => '4100.00']);
    });

    it('starts a buffet order with its covers, which go to no ticket and stay unsent', function (): void {
        $lunch = BuffetSession::query()->where('name', 'Lunch')->value('id');

        $response = send([
            'order_id' => (string) Str::ulid(),
            'order_type' => 'buffet',
            'buffet' => ['session_id' => $lunch, 'adults' => 2, 'children' => 1],
            'lines' => [sendLine(($this->item)('602'))],
        ], ($this->staff)())->assertOk();

        expect(collect($response->json('data.lines'))->map(fn (array $l): string => "{$l['kind']} {$l['status']} ".($l['ticket'] ?? '-'))->all())
            ->toBe(['buffet_cover pending -', 'buffet_cover pending -', 'item sent BOT-0001'])
            ->and($response->json('data.order.label'))->toBe('Lunch buffet A-0119')
            ->and($response->json('data.order.guests'))->toBe(3)
            ->and(KitchenTicket::query()->count())->toBe(1);
    });
});

describe('a later Send', function (): void {
    it('sends only the new lines, on new tickets, and never changes a sent line', function (): void {
        $headers = ($this->staff)();
        $body = kottuOrder();
        send($body, $headers)->assertOk();

        $body['lines'][0]['quantity'] = 5;
        $body['lines'][] = sendLine(($this->item)('401'));
        $response = send($body, $headers)->assertOk();

        expect(collect($response->json('data.tickets'))->pluck('number')->all())->toBe(['KOT-0002'])
            ->and(OrderLine::query()->find($body['lines'][0]['id'])->quantity)->toBe(2)
            ->and(Order::query()->sole()->number)->toBe('A-0119');
    });

    it('voids an unsent line the terminal no longer has, and keeps it', function (): void {
        MenuItemOutlet::query()->where('menu_item_id', ($this->item)('606'))->update(['station_id' => null]);
        $headers = ($this->staff)();
        $body = kottuOrder();
        $body['lines'][] = $water = sendLine(($this->item)('606'));
        send($body, $headers)->assertOk();
        expect(OrderLine::query()->find($water['id'])->status)->toBe(LineStatus::Pending);

        array_pop($body['lines']);
        send($body, $headers)->assertOk();

        expect(OrderLine::query()->find($water['id'])->status)->toBe(LineStatus::Voided)
            ->and(Order::query()->sole()->subtotal)->toBe('4150.00');
    });

    it('opens a bill-printed order again', function (): void {
        $headers = ($this->staff)();
        $body = kottuOrder();
        send($body, $headers)->assertOk();
        Order::query()->update(['status' => OrderStatus::BillPrinted, 'bill_printed_at' => now()]);

        $body['lines'][] = sendLine(($this->item)('401'));
        send($body, $headers)->assertOk()->assertJsonPath('data.order.status', 'open');

        expect(Order::query()->sole()->bill_printed_at)->toBeNull();
    });

    it('answers a retry with the same key with the first result, and sends nothing twice', function (): void {
        $headers = [...($this->staff)(), 'Idempotency-Key' => (string) Str::ulid()];
        $body = kottuOrder();

        $first = $this->postJson('api/orders/send', $body, $headers)->assertOk()->json();
        $this->postJson('api/orders/send', $body, $headers)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertExactJson($first);

        expect(KitchenTicket::query()->count())->toBe(2);
    });
});

describe('refusals', function (): void {
    it('refuses a dish or options the menu no longer has', function (string $change, string $field, string $message): void {
        $body = kottuOrder();
        match ($change) {
            'switched off' => MenuItem::query()->whereKey(($this->item)('104'))->update(['is_active' => false]),
            'not sold here' => MenuItemOutlet::query()->where('menu_item_id', ($this->item)('104'))->delete(),
            'no protein' => $body['lines'][0]['modifier_ids'] = [($this->option)('101', 'Hot')],
            'another dish\'s option' => $body['lines'][0]['modifier_ids'][] = ($this->option)('102', 'Papadam'),
        };

        send($body, ($this->staff)())->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
        expect(Order::query()->count())->toBe(0);
    })->with([
        'switched off' => ['switched off', 'lines.1.menu_item_id', SendOrder::NOT_SOLD],
        'not sold here' => ['not sold here', 'lines.1.menu_item_id', SendOrder::NOT_SOLD],
        'no protein' => ['no protein', 'lines.0.modifier_ids', 'The options of Chicken Kottu have changed. Refresh the menu and try again.'],
        'another dish\'s option' => ['another dish\'s option', 'lines.0.modifier_ids', 'The options of Chicken Kottu have changed. Refresh the menu and try again.'],
    ]);

    it('refuses a paid order, or one sent as another type', function (OrderStatus $status, string $type, string $message): void {
        $headers = ($this->staff)();
        $body = kottuOrder();
        send($body, $headers)->assertOk();
        Order::query()->update(['status' => $status]);

        send([...$body, 'order_type' => $type, 'guest' => ['customer_name' => 'Nimal', 'customer_phone' => '0771234567', 'delivery_address' => 'Galle Rd']], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['order_id' => $message]);
    })->with([
        'paid' => [OrderStatus::Paid, 'takeaway', 'This order is already paid.'],
        'voided' => [OrderStatus::Voided, 'takeaway', 'This order was voided.'],
        'another type' => [OrderStatus::Open, 'delivery', 'This order was sent as a Takeaway order.'],
    ]);

    it('asks for the rider\'s details before a delivery goes', function (): void {
        send(kottuOrder(['order_type' => 'delivery', 'guest' => ['customer_name' => 'Nimal']]), ($this->staff)())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest.customer_phone' => 'Enter a phone number and address for the rider.']);
    });

    it('is for staff who may send, and needs an Idempotency-Key', function (): void {
        send(kottuOrder(), ($this->staff)('reception'))->assertForbidden();
        $this->postJson('api/orders/send', kottuOrder(), ($this->staff)())->assertStatus(428);
    });
});

describe('printing', function (): void {
    beforeEach(function (): void {
        $this->sent = [];
        $sent = &$this->sent;
        $this->transport = new class($sent) implements PrinterTransport
        {
            public bool $down = false;

            /** @param array<int, array{printer: string, bytes: string}> $sent */
            public function __construct(public array &$sent) {}

            public function send(Printer $printer, string $bytes): void
            {
                if ($this->down) {
                    throw new RuntimeException('Connection refused');
                }
                $this->sent[] = ['printer' => $printer->name, 'bytes' => $bytes];
            }
        };
        app()->instance(PrinterTransport::class, $this->transport);
    });

    it('queues one print job per ticket after the Send, with kitchen.kot_copies slips', function (): void {
        app(UpdateSetting::class)->handle('kitchen.kot_copies', 2, SettingScope::Outlet, $this->terminal->outlet_id);

        send(kottuOrder(), ($this->staff)())->assertOk();

        Queue::assertPushed(PrintDocumentJob::class, 2);
        expect(PrintJob::query()->with('printer')->get()->map(fn (PrintJob $j): string => "{$j->printer->name} {$j->document->value} {$j->copies} {$j->status->value}")->sort()->values()->all())
            ->toBe(['Bar printer kot 2 queued', 'Kitchen printer kot 2 queued']);
    });

    it('prints nothing for a station with no printer; its tickets show only on the display', function (): void {
        Station::query()->where('code', 'bar')->update(['printer_id' => null]);

        send(kottuOrder(), ($this->staff)())->assertOk();

        expect(PrintJob::query()->count())->toBe(1);
    });

    it('prints the slip on the station\'s printer', function (): void {
        send(kottuOrder(), ($this->staff)())->assertOk();
        $job = PrintJob::query()->whereHas('printer', fn ($q) => $q->where('name', 'Kitchen printer'))->sole();

        (new PrintDocumentJob($job->id))->handle($this->transport, app(TicketPaper::class), app(KitchenTicketRenderer::class));

        expect($job->fresh()->status)->toBe(PrintJobStatus::Done)
            ->and($this->sent[0]['printer'])->toBe('Kitchen printer')
            ->and($this->sent[0]['bytes'])->toContain('KITCHEN ORDER TICKET', 'KOT-0001', '2 x Chicken Kottu', '- Chicken', '* no onions', 'Order A-0119, POS-01, Nimali', 'NOTE: ', 'Pack separately', '3 item(s)')
            ->and($this->sent[0]['bytes'])->not->toContain('COPY');
    });

    it('marks a print failed after its last try and tells the outlet\'s screens', function (): void {
        Event::fake([PrintFailed::class]);
        send(kottuOrder(), ($this->staff)())->assertOk();
        $job = PrintJob::query()->whereHas('printer', fn ($q) => $q->where('name', 'Kitchen printer'))->sole();

        (new PrintDocumentJob($job->id))->failed(new RuntimeException('Connection refused'));

        expect($job->fresh()->only(['status', 'last_error']))->toBe(['status' => PrintJobStatus::Failed, 'last_error' => 'Connection refused'])
            ->and($job->printer->fresh()->last_error_at)->not->toBeNull();
        Event::assertDispatched(PrintFailed::class, fn (PrintFailed $e): bool => $e->message === 'The kitchen printer (192.168.1.51) is not answering. KOT-0001 did not print.');
    });
});

describe('reprint', function (): void {
    it('lists the order\'s tickets, then reprints them all as copies, logged', function (): void {
        $headers = ($this->staff)();
        send(kottuOrder(), $headers)->assertOk();
        $order = Order::query()->sole();
        PrintJob::query()->delete();

        $this->getJson("api/orders/{$order->id}/tickets", $headers)->assertOk()->assertJsonPath('data.0.number', 'KOT-0001')->assertJsonPath('data.1.number', 'BOT-0001');
        $this->postJson("api/orders/{$order->id}/reprint", [], [...$headers, 'Idempotency-Key' => (string) Str::ulid()])
            ->assertOk()->assertExactJson(['data' => ['tickets' => ['KOT-0001', 'BOT-0001']]]);

        expect(PrintJob::query()->pluck('is_copy')->unique()->all())->toBe([true])
            ->and(PrintJob::query()->count())->toBe(2)
            ->and(KitchenTicket::query()->pluck('reprint_count')->unique()->all())->toBe([1])
            ->and(Activity::query()->where('log_name', 'kitchen')->sole()->properties['tickets'])->toBe(['KOT-0001', 'BOT-0001']);
    });

    it('keeps another outlet\'s orders out of reach', function (): void {
        $headers = ($this->staff)();
        send(kottuOrder(), $headers)->assertOk();
        $order = Order::query()->sole();
        $order->forceFill(['outlet_id' => Outlet::factory()->create()->id])->save();

        $this->getJson("api/orders/{$order->id}/tickets", $headers)->assertNotFound();
    });
});
