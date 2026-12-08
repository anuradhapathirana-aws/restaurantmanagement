<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Support\Approvals;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Actions\ApplyLineDiscount;
use App\Modules\Orders\Actions\VoidOrderLine;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TableSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

/*
 * Spec §9 on the server. The sample order is takeaway (no service charge), at the prototype's
 * prices: 2 × Egg Hoppers (104, kitchen, 450) + 1 × King Coconut (602, bar, 400) = 1,300.00,
 * VAT 18%.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, TableSeeder::class, ReasonSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->manager = dvStaff('manager', 'Ruwan Silva', '5555');
    $this->cashierUser = dvStaff('cashier', 'Nimali Perera', '1111');
    $this->cashier = dvHeaders($this->cashierUser, '1111');
    $this->item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
    $this->reason = fn (string $label): string => Reason::query()->where('label', $label)->value('id');
});

function dvStaff(string $role, string $name, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin, 'name' => $name, 'short_name' => explode(' ', $name)[0]]);
    $user->assignRole($role);
    $user->outlets()->attach(test()->terminal->outlet_id);

    return $user;
}

/** @return array<string, string> */
function dvHeaders(User $user, string $pin): array
{
    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => $pin])->json('data.session')];
}

function dvWrite(string $method, string $uri, array $body, ?array $headers = null): TestResponse
{
    return test()->json($method, "api/{$uri}", $body, [...($headers ?? test()->cashier), 'Idempotency-Key' => (string) Str::ulid()]);
}

/** The sample takeaway order's Send body: 2 × Egg Hoppers, 1 × King Coconut. */
function dvOrder(array $hoppers = [], array $more = []): array
{
    return [
        'order_id' => (string) Str::ulid(),
        'order_type' => 'takeaway',
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => (test()->item)('104'), 'quantity' => 2, ...$hoppers],
            ['id' => (string) Str::ulid(), 'menu_item_id' => (test()->item)('602'), 'quantity' => 1],
        ],
        ...$more,
    ];
}

/** A manager's approval by PIN; returns its id. */
function dvApprove(array $body): string
{
    return test()->postJson('api/approvals', ['pin' => '5555', ...$body], test()->cashier)->assertCreated()->json('data.id');
}

describe('line discounts', function (): void {
    it('takes a discount within the cashier limit with Send', function (): void {
        $body = dvOrder(['discount_percent' => 10]);

        dvWrite('POST', 'orders/send', $body)->assertOk();

        $order = Order::query()->sole();
        expect(OrderLine::query()->find($body['lines'][0]['id'])->only(['discount_percent', 'discount_amount', 'discount_approval_id']))
            ->toBe(['discount_percent' => '10.00', 'discount_amount' => '90.00', 'discount_approval_id' => null])
            ->and($order->only(['subtotal', 'line_discount_total', 'tax_amount', 'total']))
            ->toBe(['subtotal' => '1300.00', 'line_discount_total' => '90.00', 'tax_amount' => '217.80', 'total' => '1427.80']);
    });

    it('needs a manager\'s approval above the limit, and the server checks it whatever the terminal showed', function (): void {
        $body = dvOrder(['discount_percent' => 15]);

        dvWrite('POST', 'orders/send', $body)->assertUnprocessable()->assertJsonValidationErrors(['approval_id' => Approvals::MISSING]);

        expect(Order::query()->count())->toBe(0);
    });

    it('takes an approved discount and records the approval on the line', function (): void {
        $body = dvOrder();
        $lineId = $body['lines'][0]['id'];
        $approval = dvApprove(['action' => 'discount', 'order_id' => $body['order_id'], 'line_id' => $lineId, 'reason_id' => ($this->reason)('Service complaint'), 'discount' => ['type' => 'percent', 'value' => 15]]);
        $body['lines'][0] += ['discount_percent' => 15, 'discount_approval_id' => $approval];

        dvWrite('POST', 'orders/send', $body)->assertOk();

        expect(OrderLine::query()->find($lineId)->only(['discount_percent', 'discount_approval_id']))->toBe(['discount_percent' => '15.00', 'discount_approval_id' => $approval])
            ->and(Activity::query()->where('event', 'line_discount')->sole()->properties->only(['new', 'reason', 'approved_by'])->all())
            ->toBe(['new' => '15.00', 'reason' => 'Service complaint', 'approved_by' => 'Ruwan']);
    });

    it('refuses an approval given for another percent or another line', function (): void {
        $body = dvOrder();
        $approval = dvApprove(['action' => 'discount', 'order_id' => $body['order_id'], 'line_id' => $body['lines'][0]['id'], 'reason_id' => ($this->reason)('Staff meal'), 'discount' => ['type' => 'percent', 'value' => 15]]);

        $higher = $body;
        $higher['lines'][0] += ['discount_percent' => 50, 'discount_approval_id' => $approval];
        dvWrite('POST', 'orders/send', $higher)->assertUnprocessable()->assertJsonValidationErrors('approval_id');

        $otherLine = $body;
        $otherLine['lines'][1] += ['discount_percent' => 15, 'discount_approval_id' => $approval];
        dvWrite('POST', 'orders/send', $otherLine)->assertUnprocessable()->assertJsonValidationErrors('approval_id');
    });

    it('lets a signed-in manager give a bigger discount directly', function (): void {
        $body = dvOrder(['discount_percent' => 50]);

        dvWrite('POST', 'orders/send', $body, dvHeaders($this->manager, '5555'))->assertOk();

        expect(OrderLine::query()->find($body['lines'][0]['id'])->discount_percent)->toBe('50.00');
    });

    it('follows the limit setting', function (): void {
        app(UpdateSetting::class)->handle('discounts.cashier_limit_percent', '20', SettingScope::Global, null, null);

        dvWrite('POST', 'orders/send', dvOrder(['discount_percent' => 15]))->assertOk();
    });

    it('refuses line discounts when they are switched off', function (): void {
        app(UpdateSetting::class)->handle('discounts.allow_line_discount', false, SettingScope::Global, null, null);

        dvWrite('POST', 'orders/send', dvOrder(['discount_percent' => 5]))
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.discount_percent' => ApplyLineDiscount::SWITCHED_OFF]);
    });

    it('changes a sent line\'s discount at once', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $lineId = $body['lines'][0]['id'];

        $order = dvWrite('PUT', "orders/{$body['order_id']}/lines/{$lineId}/discount", ['discount_percent' => 10])->assertOk()->json('data');

        expect(collect($order['lines'])->firstWhere('id', $lineId)['discount_percent'])->toBe('10.00')
            ->and($order['total'])->toBe('1427.80')
            ->and(OrderLine::query()->find($lineId)->status)->toBe(LineStatus::Sent);
    });
});

describe('the order discount', function (): void {
    it('takes a percent off within the limit, with its reason', function (): void {
        $body = dvOrder(more: ['discount' => ['type' => 'percent', 'value' => 10, 'reason_id' => ($this->reason)('Regular guest')]]);

        $order = dvWrite('POST', 'orders/send', $body)->assertOk()->json('data.order');

        expect($order['discount_amount'])->toBe('130.00')->and($order['total'])->toBe('1380.60')
            ->and(Order::query()->sole()->discount_reason_id)->toBe(($this->reason)('Regular guest'));
    });

    it('needs approval for an amount above 10% of what is left', function (): void {
        $body = dvOrder(more: ['discount' => ['type' => 'amount', 'value' => 131, 'reason_id' => ($this->reason)('Regular guest')]]);
        dvWrite('POST', 'orders/send', $body)->assertUnprocessable()->assertJsonValidationErrors('approval_id');

        $body['discount']['value'] = 130;
        dvWrite('POST', 'orders/send', $body)->assertOk();
    });

    it('counts line discounts when it checks an amount', function (): void {
        // 1,300 − 90 line discount = 1,210 left; 10% of that is 121.
        $body = dvOrder(['discount_percent' => 10], ['discount' => ['type' => 'amount', 'value' => 125, 'reason_id' => ($this->reason)('Regular guest')]]);

        dvWrite('POST', 'orders/send', $body)->assertUnprocessable()->assertJsonValidationErrors('approval_id');
    });

    it('takes an approved discount above the limit', function (): void {
        $body = dvOrder();
        $approval = dvApprove(['action' => 'discount', 'order_id' => $body['order_id'], 'reason_id' => ($this->reason)('Manager offer'), 'discount' => ['type' => 'percent', 'value' => 25]]);
        $body += ['discount' => ['type' => 'percent', 'value' => 25, 'reason_id' => ($this->reason)('Manager offer')], 'discount_approval_id' => $approval];

        dvWrite('POST', 'orders/send', $body)->assertOk();

        expect(Order::query()->sole()->only(['discount_value', 'discount_amount', 'discount_approval_id']))
            ->toBe(['discount_value' => '25.00', 'discount_amount' => '325.00', 'discount_approval_id' => $approval]);
    });

    it('needs a reason while the setting says so', function (): void {
        dvWrite('POST', 'orders/send', dvOrder(more: ['discount' => ['type' => 'percent', 'value' => 5]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['discount.reason_id' => 'Pick a reason.']);

        app(UpdateSetting::class)->handle('discounts.require_reason', false, SettingScope::Global, null, null);
        dvWrite('POST', 'orders/send', dvOrder(more: ['discount' => ['type' => 'percent', 'value' => 5]]))->assertOk();
    });

    it('is saved at once on an order already sent, removed with null, and logged', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();

        $order = dvWrite('PUT', "orders/{$body['order_id']}/discount", ['discount' => ['type' => 'amount', 'value' => 100, 'reason_id' => ($this->reason)('Regular guest')]])
            ->assertOk()->json('data');
        expect($order['discount'])->toBe(['type' => 'amount', 'value' => '100.00', 'reason_id' => ($this->reason)('Regular guest')])
            ->and($order['discount_amount'])->toBe('100.00');

        $order = dvWrite('PUT', "orders/{$body['order_id']}/discount", ['discount' => null])->assertOk()->json('data');
        expect($order['discount'])->toBeNull()->and($order['total'])->toBe('1534.00')
            ->and(Activity::query()->whereIn('event', ['discount_applied', 'discount_removed'])->pluck('event')->all())->toBe(['discount_applied', 'discount_removed']);
    });

    it('stays when a later Send leaves it out', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        dvWrite('PUT', "orders/{$body['order_id']}/discount", ['discount' => ['type' => 'percent', 'value' => 10, 'reason_id' => ($this->reason)('Regular guest')]])->assertOk();

        dvWrite('POST', 'orders/send', [...$body, 'lines' => [['id' => (string) Str::ulid(), 'menu_item_id' => ($this->item)('602'), 'quantity' => 1]]])->assertOk();

        expect(Order::query()->sole()->only(['discount_value', 'discount_amount']))->toBe(['discount_value' => '10.00', 'discount_amount' => '170.00']);
    });

    it('refuses a paid order', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        Order::query()->whereKey($body['order_id'])->update(['status' => OrderStatus::Paid]);

        dvWrite('PUT', "orders/{$body['order_id']}/discount", ['discount' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['order' => 'This order is already paid.']);
    });
});

describe('voiding a sent line', function (): void {
    it('voids it with a manager\'s approval, prints a VOID ticket at its station and logs it', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $lineId = $body['lines'][0]['id'];
        $approval = dvApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $lineId, 'reason_id' => ($this->reason)('Out of stock')]);

        $data = dvWrite('POST', "orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk()->json('data');

        expect($data['approved_by'])->toBe('Ruwan')
            ->and($data['tickets'])->toHaveCount(1)
            ->and($data['tickets'][0])->toMatchArray(['number' => 'KOT-0002', 'is_void' => true])
            ->and($data['order']['total'])->toBe('472.00')
            ->and(collect($data['order']['lines'])->pluck('id')->all())->not->toContain($lineId);

        $line = OrderLine::query()->find($lineId);
        $ticket = KitchenTicket::query()->where('kind', TicketKind::Void)->sole();
        expect($line->only(['status', 'void_approval_id']))->toBe(['status' => LineStatus::Voided, 'void_approval_id' => $approval])
            ->and($ticket->lines()->sole()->only(['order_line_id', 'quantity', 'note']))->toBe(['order_line_id' => $lineId, 'quantity' => 2, 'note' => 'Out of stock'])
            ->and(PrintJob::query()->where('printable_id', $ticket->id)->count())->toBe(1)
            ->and(Activity::query()->where('event', 'line_voided')->sole()->properties->only(['reason', 'approved_by', 'amount'])->all())
            ->toEqual(['reason' => 'Out of stock', 'approved_by' => 'Ruwan', 'amount' => '900.00']);
    });

    it('shows the VOID ticket on the display but does not print it when the setting is off', function (): void {
        app(UpdateSetting::class)->handle('kitchen.print_void_ticket', false, SettingScope::Global, null, null);
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $lineId = $body['lines'][1]['id'];
        $approval = dvApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $lineId, 'reason_id' => ($this->reason)('Customer changed mind')]);

        dvWrite('POST', "orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk();

        $ticket = KitchenTicket::query()->where('kind', TicketKind::Void)->sole();
        expect($ticket->number)->toBe('BOT-0002')
            ->and(PrintJob::query()->where('printable_id', $ticket->id)->exists())->toBeFalse();
    });

    it('needs the approval for this line', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        [$hoppers, $coconut] = array_column($body['lines'], 'id');
        $forHoppers = dvApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $hoppers, 'reason_id' => ($this->reason)('Out of stock')]);

        dvWrite('POST', "orders/{$body['order_id']}/lines/{$coconut}/void", ['approval_id' => $forHoppers])
            ->assertUnprocessable()->assertJsonValidationErrors(['approval_id' => Approvals::MISSING]);
        dvWrite('POST', "orders/{$body['order_id']}/lines/{$coconut}/void", [])->assertUnprocessable()->assertJsonValidationErrors('approval_id');

        expect(OrderLine::query()->find($coconut)->status)->toBe(LineStatus::Sent);
    });

    it('refuses a line that was not sent', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $pending = (string) Str::ulid();
        OrderLine::query()->find($body['lines'][0]['id'])->replicate()->forceFill(['id' => $pending, 'status' => LineStatus::Pending, 'position' => 9])->save();

        dvWrite('POST', "orders/{$body['order_id']}/lines/{$pending}/void", ['approval_id' => (string) Str::ulid()])
            ->assertUnprocessable()->assertJsonValidationErrors(['line' => VoidOrderLine::NOT_SENT]);
    });

    it('answers a retry with the first result', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $lineId = $body['lines'][0]['id'];
        $approval = dvApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $lineId, 'reason_id' => ($this->reason)('Out of stock')]);
        $key = (string) Str::ulid();

        $first = $this->postJson("api/orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval], [...$this->cashier, 'Idempotency-Key' => $key])->assertOk();
        $again = $this->postJson("api/orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval], [...$this->cashier, 'Idempotency-Key' => $key])->assertOk();

        expect($again->json())->toEqual($first->json())
            ->and(KitchenTicket::query()->where('kind', TicketKind::Void)->count())->toBe(1);
    });
});

describe('voiding the whole order', function (): void {
    it('prints VOID tickets per station, voids every line, frees the table and keeps the total', function (): void {
        $table = DiningTable::query()->where('code', 'T4')->sole();
        $orderId = dvWrite('POST', "tables/{$table->id}/seat", [])->assertCreated()->json('data.id');
        $body = dvOrder(more: ['order_id' => $orderId, 'order_type' => 'dine_in']);
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $total = Order::query()->find($orderId)->total;
        $approval = dvApprove(['action' => 'void_order', 'order_id' => $orderId, 'reason_id' => ($this->reason)('Customer left')]);

        $data = dvWrite('POST', "orders/{$orderId}/void", ['approval_id' => $approval])->assertOk()->json('data');

        $order = Order::query()->find($orderId);
        expect(collect($data['tickets'])->pluck('number')->all())->toBe(['KOT-0002', 'BOT-0002'])
            ->and($data['order']['status'])->toBe('voided')
            ->and($order->only(['status', 'total', 'void_approval_id']))->toBe(['status' => OrderStatus::Voided, 'total' => $total, 'void_approval_id' => $approval])
            ->and(OrderLine::query()->where('order_id', $orderId)->pluck('status')->unique()->all())->toBe([LineStatus::Voided])
            ->and($table->refresh()->status)->toBe(TableStatus::Free)
            ->and(Approval::query()->find($approval)->amount)->toBe($total)
            ->and(Activity::query()->where('event', 'order_voided')->sole()->properties->only(['reason', 'approved_by'])->all())
            ->toBe(['reason' => 'Customer left', 'approved_by' => 'Ruwan']);
    });

    it('prints nothing for an order with nothing sent', function (): void {
        $table = DiningTable::query()->where('code', 'T2')->sole();
        $orderId = dvWrite('POST', "tables/{$table->id}/seat", [])->assertCreated()->json('data.id');
        $approval = dvApprove(['action' => 'void_order', 'order_id' => $orderId, 'reason_id' => ($this->reason)('Entered by mistake')]);

        $data = dvWrite('POST', "orders/{$orderId}/void", ['approval_id' => $approval])->assertOk()->json('data');

        expect($data['tickets'])->toBe([])->and($table->refresh()->status)->toBe(TableStatus::Free);
    });

    it('refuses a paid order and an approval for another order', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $other = dvApprove(['action' => 'void_order', 'order_id' => (string) Str::ulid(), 'reason_id' => ($this->reason)('Customer left'), 'amount' => 10]);

        dvWrite('POST', "orders/{$body['order_id']}/void", ['approval_id' => $other])->assertUnprocessable()->assertJsonValidationErrors('approval_id');

        Order::query()->whereKey($body['order_id'])->update(['status' => OrderStatus::Paid]);
        dvWrite('POST', "orders/{$body['order_id']}/void", ['approval_id' => $other])
            ->assertUnprocessable()->assertJsonValidationErrors(['order' => 'This order is already paid.']);
    });

    it('stops a voided order taking another Send', function (): void {
        $body = dvOrder();
        dvWrite('POST', 'orders/send', $body)->assertOk();
        $approval = dvApprove(['action' => 'void_order', 'order_id' => $body['order_id'], 'reason_id' => ($this->reason)('Customer left')]);
        dvWrite('POST', "orders/{$body['order_id']}/void", ['approval_id' => $approval])->assertOk();

        dvWrite('POST', 'orders/send', $body)->assertUnprocessable()->assertJsonValidationErrors(['order_id' => 'This order was voided.']);
    });
});

it('keeps voids and discounts to the terminal\'s own outlet', function (): void {
    $body = dvOrder();
    dvWrite('POST', 'orders/send', $body)->assertOk();
    Order::query()->whereKey($body['order_id'])->update(['outlet_id' => Outlet::factory()->create()->id]);

    dvWrite('PUT', "orders/{$body['order_id']}/discount", ['discount' => null])->assertNotFound();
});
