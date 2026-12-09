<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Enums\ShiftStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Models\CashDrawerEvent;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Models\Shift;
use App\Modules\Billing\Models\ShiftCashCount;
use App\Modules\Billing\Models\ShiftReport;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Renderers\ShiftReportRenderer;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TableSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

/*
 * Spec Â§11 on the server. The till opens with a float of 5,000. The sample takeaway order is
 * 2 Ã— Egg Hoppers (104, 450) + 1 Ã— King Coconut (602, 400) = 1,300.00 + VAT 18% = 1,534.00.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, TableSeeder::class, ReasonSeeder::class, PaymentMethodSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->cashierUser = cuStaff('cashier', 'Nimali Perera', '1111');
    $this->manager = cuStaff('manager', 'Ruwan Silva', '5555');
    $this->cashier = cuHeaders($this->cashierUser, '1111');
    cuWrite('POST', 'shifts', ['opening_float' => '5000'])->assertCreated();
    $this->shift = Shift::query()->open()->where('terminal_id', $this->terminal->id)->sole();
});

function cuStaff(string $role, string $name, string $pin, ?Terminal $terminal = null): User
{
    $user = User::factory()->create(['pin' => $pin, 'name' => $name, 'short_name' => explode(' ', $name)[0]]);
    $user->assignRole($role);
    $user->outlets()->attach(($terminal ?? test()->terminal)->outlet_id);

    return $user;
}

/** @return array<string, string> */
function cuHeaders(User $user, string $pin): array
{
    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => $pin])->assertCreated()->json('data.session')];
}

function cuWrite(string $method, string $uri, array $body = [], ?array $headers = null, ?string $key = null): TestResponse
{
    return test()->json($method, "api/{$uri}", $body, [...($headers ?? test()->cashier), 'Idempotency-Key' => $key ?? (string) Str::ulid()]);
}

/** Sends the sample takeaway order and returns its id. */
function cuSentOrder(): string
{
    $orderId = (string) Str::ulid();
    cuWrite('POST', 'orders/send', [
        'order_id' => $orderId,
        'order_type' => 'takeaway',
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => MenuItem::query()->where('code', '104')->value('id'), 'quantity' => 2],
            ['id' => (string) Str::ulid(), 'menu_item_id' => MenuItem::query()->where('code', '602')->value('id'), 'quantity' => 1],
        ],
    ])->assertOk();

    return $orderId;
}

function cuPaid(string $method, string $amount = '1534.00'): string
{
    $orderId = cuSentOrder();
    cuWrite('POST', "orders/{$orderId}/payments", ['tenders' => [['method' => $method, 'amount' => $amount]], 'amount_due' => '1534.00'])->assertOk();

    return $orderId;
}

/** The manager's approval to close the till's shift, with their PIN. */
function cuCloseApproval(?array $headers = null): string
{
    return test()->postJson('api/approvals', [
        'action' => 'close_shift',
        'reason_id' => Reason::query()->where('context', ReasonContext::CloseShift)->orderBy('sort')->value('id'),
        'pin' => '5555',
    ], $headers ?? test()->cashier)->assertCreated()->json('data.id');
}

/** 3 Ã— 1,000 + 2 Ã— 100 + 1 Ã— 5 = 3,205.00 */
function cuCounts(): array
{
    return [['denomination' => '1000', 'quantity' => 3], ['denomination' => '100', 'quantity' => 2], ['denomination' => '5', 'quantity' => 1], ['denomination' => '50', 'quantity' => 0]];
}

function cuAdvance(string $method, string $amount, AdvanceStatus $status, array $more = []): Advance
{
    static $n = 0;

    return Advance::query()->create([
        'outlet_id' => test()->terminal->outlet_id,
        'number' => 'ADV-T'.(++$n),
        'advanceable_type' => 'table_reservation',
        'advanceable_id' => (string) Str::ulid(),
        'amount' => $amount,
        'payment_method_id' => PaymentMethod::query()->where('code', $method)->value('id'),
        'status' => $status,
        'shift_id' => test()->shift->id,
        'terminal_id' => test()->terminal->id,
        'taken_by' => test()->cashierUser->id,
        ...$status === AdvanceStatus::Held ? [] : ['settled_shift_id' => test()->shift->id, 'settled_at' => now()],
        ...$more,
    ]);
}

describe('the shift summary', function (): void {
    it('shows "no shift" on a till with no open shift', function (): void {
        $desk = Terminal::query()->where('code', 'FD-01')->sole();
        Sanctum::actingAs($desk);
        $manager = cuHeaders($this->manager, '5555');

        $this->getJson('api/cashup', $manager)->assertOk()->assertJsonPath('data.shift', null)->assertJsonPath('data.summary', null);
    });

    it('adds up sales by method and group, and expects the float plus cash sales in the drawer', function (): void {
        cuPaid('cash', '2000');
        cuPaid('visa');
        cuPaid('bank');

        $data = $this->getJson('api/cashup', $this->cashier)->assertOk()->json('data');

        expect($data['shift']['opening_float'])->toBe('5000.00')
            ->and($data['summary'])->toMatchArray([
                'drawer' => 'restaurant',
                'receipts' => 3,
                'opening_float' => '5000.00',
                'expected' => '6534.00',
            ])
            ->and($data['summary']['sales'])->toMatchArray(['cash' => '1534.00', 'cards' => '1534.00', 'other' => '1534.00', 'rooms' => '0.00', 'total' => '4602.00'])
            ->and(array_column($data['summary']['sales']['by_method'], 'amount', 'code'))->toBe(['cash' => '1534.00', 'visa' => '1534.00', 'bank' => '1534.00']);
    });

    it('keeps advances apart from sales: taken, used, refunded (with what was returned), kept, and the cash part in the drawer', function (): void {
        cuAdvance('cash', '4000', AdvanceStatus::Held);
        cuAdvance('visa', '3000', AdvanceStatus::Held);
        cuAdvance('cash', '2000', AdvanceStatus::Refunded);
        cuAdvance('cash', '5000', AdvanceStatus::Used, ['returned_amount' => '1000']);
        cuAdvance('bank', '1500', AdvanceStatus::Kept);

        $summary = $this->getJson('api/cashup', $this->cashier)->json('data.summary');

        expect($summary['advances'])->toMatchArray([
            'count' => 5,
            'taken' => '15500.00',
            'used' => '4000.00',
            'refunded' => '3000.00',
            'kept' => '1500.00',
            'cash_net' => '8000.00',
        ])
            ->and($summary['sales']['total'])->toBe('0.00')
            ->and($summary['expected'])->toBe('13000.00')
            ->and(array_column($summary['advances']['by_method'], 'amount', 'code'))->toMatchArray(['cash' => '11000.00', 'visa' => '3000.00', 'bank' => '1500.00', 'master' => '0.00']);
    });

    it('counts discounts on the bills it paid, only the voids carried out, and the outlet\'s open orders', function (): void {
        $paid = cuPaid('cash');
        Order::query()->whereKey($paid)->update(['line_discount_total' => '45.00', 'discount_amount' => '100.00']);
        $open = cuSentOrder();

        $line = OrderLine::query()->where('order_id', $open)->firstOrFail();
        $void = fn (): Approval => Approval::query()->create([
            'action' => ApprovalAction::VoidLine, 'approvable_type' => 'order_line', 'approvable_id' => $line->id, 'amount' => '450.00',
            'requested_by' => $this->cashierUser->id, 'approved_by' => $this->manager->id, 'terminal_id' => $this->terminal->id, 'shift_id' => $this->shift->id,
        ]);
        $done = $void();
        $void(); // approved, then not carried out
        OrderLine::query()->whereKey($line->id)->update(['void_approval_id' => $done->id]);

        $summary = $this->getJson('api/cashup', $this->cashier)->json('data.summary');

        expect($summary['discounts'])->toBe('145.00')
            ->and($summary['voids'])->toBe(['count' => 1, 'amount' => '450.00'])
            ->and($summary['open_orders'])->toBe(['count' => 1, 'total' => '1534.00']);
    });

    it('adds the cash rounding of its payments', function (): void {
        foreach (['enabled' => true, 'applies_to' => 'cash_only', 'step' => 5] as $key => $value) {
            app(UpdateSetting::class)->handle("money.cash_rounding.{$key}", $value, SettingScope::Global);
        }
        cuPaid('cash', '1535');

        $summary = $this->getJson('api/cashup', $this->cashier)->json('data.summary');

        expect($summary['rounding'])->toBe('1.00')
            ->and($summary['sales']['cash'])->toBe('1535.00');
    });

    it('is the front desk drawer on a desk terminal', function (): void {
        $desk = Terminal::query()->where('code', 'FD-01')->sole();
        Sanctum::actingAs($desk);
        $sachini = cuStaff('reception', 'Sachini Fernando', '4444', $desk);
        $headers = cuHeaders($sachini, '4444');
        cuWrite('POST', 'shifts', ['opening_float' => '2000'], $headers)->assertCreated();

        expect($this->getJson('api/cashup', $headers)->assertOk()->json('data.summary.drawer'))->toBe('front_desk')
            ->and(cuWrite('POST', 'cashup/x-report', [], $headers)->assertOk()->json('data.paper'))->toMatchArray(['terminal' => 'FD-01', 'staff_label' => 'Receptionist', 'staff' => 'Sachini']);
    });

    it('is only for cashiers, receptionists and managers', function (): void {
        $waiter = cuStaff('waiter', 'Kasun Bandara', '3333');
        $headers = cuHeaders($waiter, '3333');

        $this->getJson('api/cashup', $headers)->assertForbidden();
        cuWrite('POST', 'cashup/x-report', [], $headers)->assertForbidden();
        cuWrite('POST', 'cashup/close', ['counts' => cuCounts(), 'approval_id' => (string) Str::ulid()], $headers)->assertForbidden();
        cuWrite('POST', 'drawer/open', [], $headers)->assertForbidden();
    });
});

describe('the X report', function (): void {
    it('freezes a reading with the number the Z will get, prints it, and keeps the shift open', function (): void {
        cuPaid('cash', '2000');

        $paper = cuWrite('POST', 'cashup/x-report')->assertOk()->json('data.paper');

        expect($paper)->toMatchArray([
            'kind' => 'X', 'title' => 'X REPORT, MID-SHIFT', 'number' => 'X-0042', 'terminal' => 'POS-01',
            'staff_label' => 'Cashier', 'staff' => 'Nimali', 'time_label' => 'Printed', 'counted' => null, 'approved_by' => null,
        ])
            ->and($paper['summary']['expected'])->toBe('6534.00')
            ->and($this->shift->fresh()->status)->toBe(ShiftStatus::Open)
            ->and(ShiftReport::query()->sole()->only(['kind', 'number']))->toMatchArray(['number' => null])
            ->and(PrintJob::query()->where('document', PrintDocument::XReport)->count())->toBe(1);

        // A later sale never changes the printed snapshot.
        cuPaid('visa');
        expect(ShiftReport::query()->sole()->data['summary']['sales']['total'])->toBe('1534.00');
    });

    it('renders the paper for the printer', function (): void {
        cuPaid('cash', '2000');
        $paper = cuWrite('POST', 'cashup/x-report')->json('data.paper');

        $bytes = app(ShiftReportRenderer::class)->render($paper);

        expect($bytes)->toContain('X REPORT, MID-SHIFT')->toContain('X-0042')->toContain('SALES BY PAYMENT')
            ->toContain('TABLE ADVANCES')->toContain('Expected cash')->not->toContain('Counted cash');
    });
});

describe('closing the shift', function (): void {
    it('stores the count, takes the Z number, prints it, signs everyone out and needs a new shift next', function (): void {
        cuPaid('cash', '2000');
        $approval = cuCloseApproval();

        $data = cuWrite('POST', 'cashup/close', ['counts' => cuCounts(), 'approval_id' => $approval])->assertOk()->json('data');

        $shift = $this->shift->fresh();
        expect($data['number'])->toBe('Z-0042')
            ->and($data['paper'])->toMatchArray([
                'kind' => 'Z', 'title' => 'Z REPORT, END OF SHIFT', 'number' => 'Z-0042', 'time_label' => 'Closed',
                'counted' => '3205.00', 'difference' => '-3329.00', 'approved_by' => 'Ruwan',
            ])
            ->and($shift->status)->toBe(ShiftStatus::Closed)
            ->and($shift->only(['expected_cash', 'counted_cash', 'difference', 'close_approval_id', 'closed_by']))->toBe([
                'expected_cash' => '6534.00', 'counted_cash' => '3205.00', 'difference' => '-3329.00', 'close_approval_id' => $approval, 'closed_by' => $this->cashierUser->id,
            ])
            ->and(ShiftCashCount::query()->orderByDesc('denomination')->get(['denomination', 'quantity', 'amount'])->toArray())->toBe([
                ['denomination' => '1000.00', 'quantity' => 3, 'amount' => '3000.00'],
                ['denomination' => '100.00', 'quantity' => 2, 'amount' => '200.00'],
                ['denomination' => '5.00', 'quantity' => 1, 'amount' => '5.00'],
            ])
            ->and(PrintJob::query()->where('document', PrintDocument::ZReport)->count())->toBe(1)
            ->and(Activity::query()->where('event', 'closed')->sole()->properties['z_report'])->toBe('Z-0042');

        $this->getJson('api/cashup', $this->cashier)->assertUnauthorized();
        expect($this->postJson('api/auth/pin', ['user_id' => $this->cashierUser->id, 'pin' => '1111'])->json('data.needs_shift'))->toBeTrue();
    });

    it('gives a retry the first Z report', function (): void {
        $key = (string) Str::ulid();
        $body = ['counts' => cuCounts(), 'approval_id' => cuCloseApproval()];

        $first = cuWrite('POST', 'cashup/close', $body, key: $key)->assertOk()->json('data.number');
        $again = cuWrite('POST', 'cashup/close', $body, key: $key)->assertOk()->json('data.number');

        expect($again)->toBe($first)->and(ShiftReport::query()->count())->toBe(1);
    });

    it('needs a count above 0 and denominations the outlet uses', function (): void {
        $approval = cuCloseApproval();

        cuWrite('POST', 'cashup/close', ['counts' => [['denomination' => '1000', 'quantity' => 0]], 'approval_id' => $approval])
            ->assertUnprocessable()->assertJsonPath('errors.counts.0', 'Count the drawer first.');
        cuWrite('POST', 'cashup/close', ['counts' => [['denomination' => '3', 'quantity' => 1]], 'approval_id' => $approval])
            ->assertUnprocessable()->assertJsonPath('errors.counts.0', 'There is no note or coin of 3.00.');

        expect($this->shift->fresh()->status)->toBe(ShiftStatus::Open);
    });

    it('needs a manager\'s approval to close this shift', function (): void {
        $discount = Approval::query()->create([
            'action' => ApprovalAction::Discount, 'approvable_type' => 'order', 'approvable_id' => (string) Str::ulid(),
            'requested_by' => $this->cashierUser->id, 'approved_by' => $this->manager->id, 'terminal_id' => $this->terminal->id,
        ]);

        cuWrite('POST', 'cashup/close', ['counts' => cuCounts(), 'approval_id' => $discount->id])
            ->assertUnprocessable()->assertJsonPath('errors.approval_id.0', 'This needs a manager\'s approval. Ask a manager again.');

        $this->postJson('api/approvals', [
            'action' => 'close_shift',
            'reason_id' => Reason::query()->where('context', ReasonContext::CloseShift)->value('id'),
            'pin' => '1111',
        ], $this->cashier)->assertUnprocessable()->assertJsonPath('errors.pin.0', 'That PIN is not right. Try again.');

        expect($this->shift->fresh()->status)->toBe(ShiftStatus::Open);
    });

    it('offers the reasons End of day, Shift change and Drawer swap', function (): void {
        expect(Reason::query()->where('context', ReasonContext::CloseShift)->orderBy('sort')->pluck('label')->all())
            ->toBe(['End of day', 'Shift change', 'Drawer swap']);
    });

    it('numbers the next shift\'s reports on from the last Z', function (): void {
        cuWrite('POST', 'cashup/close', ['counts' => cuCounts(), 'approval_id' => cuCloseApproval()])->assertOk();
        $this->cashier = cuHeaders($this->cashierUser, '1111');
        cuWrite('POST', 'shifts', ['opening_float' => '5000'])->assertCreated();

        expect(cuWrite('POST', 'cashup/x-report')->json('data.paper.number'))->toBe('X-0043');
    });

    it('refuses a close when the till has no open shift', function (): void {
        $approval = cuCloseApproval();
        $this->shift->forceFill(['status' => ShiftStatus::Closed])->save();

        cuWrite('POST', 'cashup/close', ['counts' => cuCounts(), 'approval_id' => $approval])
            ->assertUnprocessable()->assertJsonPath('errors.shift.0', 'This till has no open shift. Sign in again to open one.');
    });
});

describe('the Drawer key', function (): void {
    it('logs a no-sale and opens the drawer', function (): void {
        cuWrite('POST', 'drawer/open')->assertCreated();

        expect(CashDrawerEvent::query()->sole()->only(['shift_id', 'user_id']))->toBe(['shift_id' => $this->shift->id, 'user_id' => $this->cashierUser->id])
            ->and(PrintJob::query()->where('document', PrintDocument::Drawer)->count())->toBe(1)
            ->and(Activity::query()->where('event', 'no-sale')->count())->toBe(1);
    });

    it('needs an open shift and a terminal with a drawer', function (): void {
        $this->shift->forceFill(['status' => ShiftStatus::Closed])->save();
        cuWrite('POST', 'drawer/open')->assertUnprocessable()->assertJsonPath('errors.drawer.0', 'This till has no open shift. Sign in again to open one.');

        $this->terminal->forceFill(['has_cash_drawer' => false])->save();
        cuWrite('POST', 'drawer/open')->assertUnprocessable()->assertJsonPath('errors.drawer.0', 'This terminal has no cash drawer.');

        expect(CashDrawerEvent::query()->count())->toBe(0);
    });
});
