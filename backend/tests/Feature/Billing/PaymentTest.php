<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Actions\TakePayment;
use App\Modules\Billing\Enums\BillSplitStatus;
use App\Modules\Billing\Models\BillSplit;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Support\SplitCalculator;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Billing\Support\Tenders;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Transport\PrinterTransport;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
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
 * Spec §10 on the server. The sample order is takeaway (no service charge), at the prototype's
 * prices: 2 × Egg Hoppers (104, 450) + 1 × King Coconut (602, 400) = 1,300.00, VAT 18% 234.00,
 * total 1,534.00. Dine-in adds service 10%: 130.00, VAT 257.40, total 1,687.40.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, TableSeeder::class, ReasonSeeder::class, PaymentMethodSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->cashierUser = payStaff('cashier', 'Nimali Perera', '1111');
    $this->cashier = payHeaders($this->cashierUser, '1111');
    payWrite('POST', 'shifts', ['opening_float' => '5000'])->assertCreated();
    $this->item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
});

function payStaff(string $role, string $name, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin, 'name' => $name, 'short_name' => explode(' ', $name)[0]]);
    $user->assignRole($role);
    $user->outlets()->attach(test()->terminal->outlet_id);

    return $user;
}

/** @return array<string, string> */
function payHeaders(User $user, string $pin): array
{
    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => $pin])->json('data.session')];
}

function payWrite(string $method, string $uri, array $body, ?array $headers = null, ?string $key = null): TestResponse
{
    return test()->json($method, "api/{$uri}", $body, [...($headers ?? test()->cashier), 'Idempotency-Key' => $key ?? (string) Str::ulid()]);
}

/** Sends the sample order (takeaway, or at a seated table) and returns its id. */
function paySentOrder(?string $tableCode = null): string
{
    $orderId = (string) Str::ulid();
    $type = 'takeaway';
    if ($tableCode !== null) {
        $table = DiningTable::query()->where('code', $tableCode)->sole();
        $orderId = payWrite('POST', "tables/{$table->id}/seat", [])->assertCreated()->json('data.id');
        $type = 'dine_in';
    }
    payWrite('POST', 'orders/send', [
        'order_id' => $orderId,
        'order_type' => $type,
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => (test()->item)('104'), 'quantity' => 2],
            ['id' => (string) Str::ulid(), 'menu_item_id' => (test()->item)('602'), 'quantity' => 1],
        ],
    ])->assertOk();

    return $orderId;
}

function pay(string $orderId, array $tenders, array $more = [], ?array $headers = null): TestResponse
{
    return payWrite('POST', "orders/{$orderId}/payments", ['tenders' => $tenders, ...$more], $headers);
}

describe('taking payment', function (): void {
    it('takes cash with change, issues the receipt and frees nothing on a takeaway', function (): void {
        $orderId = paySentOrder();

        $data = pay($orderId, [['method' => 'cash', 'amount' => '2000']], ['amount_due' => '1534.00'])->assertOk()->json('data');

        $payment = Payment::query()->sole();
        expect($data['receipt'])->toMatchArray(['number' => 'B01-001087', 'total' => '1534.00', 'change' => '466.00', 'methods' => ['Cash']])
            ->and($data['order']['status'])->toBe('paid')
            ->and($payment->only(['amount', 'tendered', 'change_given']))->toBe(['amount' => '1534.00', 'tendered' => '2000.00', 'change_given' => '466.00'])
            ->and($payment->shift_id)->not->toBeNull()
            ->and(Order::query()->find($orderId)->paid_at)->not->toBeNull()
            ->and(Activity::query()->where('event', 'paid')->sole()->properties['receipt'])->toBe('B01-001087');
    });

    it('fills the receipt paper as the prototype prints it', function (): void {
        $orderId = paySentOrder();

        $paper = pay($orderId, [['method' => 'cash', 'amount' => '2000']])->assertOk()->json('data.receipt.paper');

        expect($paper)->toMatchArray([
            'kind' => 'receipt',
            'heading' => 'Receipt B01-001087',
            'staff' => 'Nimali',
            'terminal' => 'POS-01',
            'subtotal' => '1300.00',
            'service' => null,
            'taxes' => [['label' => 'VAT 18%', 'amount' => '234.00']],
            'total' => '1534.00',
            'rounding' => null,
            'tenders' => [['name' => 'Cash', 'amount' => '2000.00']],
            'change' => '466.00',
            'footer' => 'Thank you. Come again!',
        ])->and($paper['lines'][0])->toMatchArray(['quantity' => 2, 'name' => 'Egg Hoppers (2)', 'amount' => '900.00']);
    });

    it('takes two methods, the card capped at what is left', function (): void {
        $orderId = paySentOrder();

        $data = pay($orderId, [['method' => 'cash', 'amount' => '534'], ['method' => 'visa', 'amount' => '1000']])->assertOk()->json('data');

        expect($data['receipt']['methods'])->toBe(['Cash', 'Visa'])
            ->and($data['receipt']['change'])->toBe('0.00')
            ->and(Payment::query()->pluck('amount')->all())->toBe(['534.00', '1000.00']);
    });

    it('lets only cash be more than what is left, and needs the full amount', function (): void {
        $orderId = paySentOrder();

        pay($orderId, [['method' => 'visa', 'amount' => '1600']])->assertUnprocessable()->assertJsonValidationErrors(['tenders' => Tenders::ONLY_CASH_OVER]);
        pay($orderId, [['method' => 'cash', 'amount' => '1000']])->assertUnprocessable()->assertJsonValidationErrors(['tenders' => Tenders::NOT_COVERED]);
        pay($orderId, [['method' => 'visa', 'amount' => '1534'], ['method' => 'cash', 'amount' => '100']])
            ->assertUnprocessable()->assertJsonValidationErrors(['tenders' => Tenders::ONLY_CASH_OVER]);

        expect(Payment::query()->count())->toBe(0)->and(Receipt::query()->count())->toBe(0);
    });

    it('keeps a reference and refuses a switched-off method or charge to room', function (): void {
        $orderId = paySentOrder();
        PaymentMethod::query()->where('code', 'cheque')->update(['is_active' => false]);

        pay($orderId, [['method' => 'cheque', 'amount' => '1534']])->assertUnprocessable()->assertJsonValidationErrors(['tenders.0.method' => TakePayment::NO_METHOD]);
        pay($orderId, [['method' => 'room', 'amount' => '1534']])->assertUnprocessable()->assertJsonValidationErrors(['tenders.0.method' => TakePayment::NO_METHOD]);
        pay($orderId, [['method' => 'bank', 'amount' => '1534', 'reference' => ' TRX-88 ']])->assertOk();

        expect(Payment::query()->sole()->reference)->toBe('TRX-88');
    });

    it('refuses when the bill changed since the terminal showed it', function (): void {
        $orderId = paySentOrder();

        pay($orderId, [['method' => 'cash', 'amount' => '2000']], ['amount_due' => '1300.00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['amount_due' => TakePayment::CHANGED]);
    });

    it('refuses items not sent yet, a paid order and a voided order', function (): void {
        $orderId = paySentOrder();
        OrderLine::query()->where('order_id', $orderId)->limit(1)->update(['status' => LineStatus::Pending]);
        pay($orderId, [['method' => 'cash', 'amount' => '2000']])->assertUnprocessable()->assertJsonValidationErrors(['order' => TakePayment::UNSENT]);

        OrderLine::query()->where('order_id', $orderId)->update(['status' => LineStatus::Sent]);
        pay($orderId, [['method' => 'cash', 'amount' => '2000']])->assertOk();
        pay($orderId, [['method' => 'cash', 'amount' => '2000']])->assertUnprocessable()->assertJsonValidationErrors(['order' => 'This order is already paid.']);
    });

    it('is not for waiters, and needs an open shift', function (): void {
        $orderId = paySentOrder();
        $waiter = payStaff('waiter', 'Kasun Fernando', '3333');

        pay($orderId, [['method' => 'cash', 'amount' => '2000']], headers: payHeaders($waiter, '3333'))->assertForbidden();

        // A second till with no cash drawer and no shift open on it.
        $till = Terminal::factory()->create(['outlet_id' => $this->terminal->outlet_id, 'has_cash_drawer' => false]);
        Sanctum::actingAs($till);
        pay($orderId, [['method' => 'cash', 'amount' => '2000']], headers: payHeaders($this->cashierUser, '1111'))
            ->assertUnprocessable()->assertJsonValidationErrors(['order' => TakePayment::NO_SHIFT]);
    });

    it('gives the first answer again on a retry, and numbers receipts in the terminal sequence', function (): void {
        $first = paySentOrder();
        $key = (string) Str::ulid();
        $a = payWrite('POST', "orders/{$first}/payments", ['tenders' => [['method' => 'cash', 'amount' => '1534']]], key: $key)->assertOk();
        $b = payWrite('POST', "orders/{$first}/payments", ['tenders' => [['method' => 'cash', 'amount' => '1534']]], key: $key)->assertOk();

        $second = paySentOrder();
        pay($second, [['method' => 'cash', 'amount' => '1534']])->assertOk();

        expect($b->json('data.receipt.number'))->toBe($a->json('data.receipt.number'))
            ->and(Receipt::query()->orderBy('number')->pluck('number')->all())->toBe(['B01-001087', 'B01-001088']);
    });
});

describe('dine-in', function (): void {
    it('prints the bill, shows it on the table, then payment frees the table', function (): void {
        $orderId = paySentOrder('T2');
        $table = DiningTable::query()->where('code', 'T2')->sole();

        $bill = payWrite('POST', "orders/{$orderId}/bill", [])->assertOk()->json('data');

        expect($bill['order']['status'])->toBe('bill_printed')
            ->and($bill['printer'])->toBe('Counter printer')
            ->and($bill['paper'])->toMatchArray(['kind' => 'bill', 'heading' => "Bill, order {$bill['order']['number']}", 'label' => 'Table T2', 'total' => '1687.40'])
            ->and($bill['paper']['service'])->toBe(['label' => 'Service charge 10%', 'amount' => '130.00'])
            ->and($table->refresh()->status)->toBe(TableStatus::BillPrinted)
            ->and(PrintJob::query()->where('document', PrintDocument::Bill)->count())->toBe(1);

        pay($orderId, [['method' => 'cash', 'amount' => '1687.40']])->assertOk();

        expect($table->refresh()->status)->toBe(TableStatus::Free)
            ->and(Order::query()->find($orderId)->status)->toBe(OrderStatus::Paid);
    });

    it('lets a waiter print the bill but not with items unsent', function (): void {
        $orderId = paySentOrder('T3');
        $waiter = payStaff('waiter', 'Kasun Fernando', '3333');
        OrderLine::query()->where('order_id', $orderId)->limit(1)->update(['status' => LineStatus::Pending]);

        payWrite('POST', "orders/{$orderId}/bill", [], payHeaders($waiter, '3333'))
            ->assertUnprocessable()->assertJsonValidationErrors(['order' => 'Send the new items before printing the bill.']);
    });
});

describe('printing after payment', function (): void {
    it('prints the receipt and opens the drawer for cash', function (): void {
        pay(paySentOrder(), [['method' => 'cash', 'amount' => '2000']])->assertOk();

        expect(PrintJob::query()->whereIn('document', ['drawer', 'receipt'])->orderBy('document')->pluck('copies', 'document')->all())->toBe(['drawer' => 1, 'receipt' => 1]);
    });

    it('opens no drawer for a card, and prints no receipt with auto print off', function (): void {
        app(UpdateSetting::class)->handle('receipts.auto_print', false, SettingScope::Outlet, $this->terminal->outlet_id);

        pay(paySentOrder(), [['method' => 'visa', 'amount' => '1534']])->assertOk();

        expect(PrintJob::query()->whereIn('document', ['drawer', 'receipt'])->count())->toBe(0);
    });

    it('prints the copies the setting asks for', function (): void {
        app(UpdateSetting::class)->handle('receipts.copies', 2, SettingScope::Outlet, $this->terminal->outlet_id);

        pay(paySentOrder(), [['method' => 'visa', 'amount' => '1534']])->assertOk();

        expect(PrintJob::query()->where('document', 'receipt')->sole()->only(['document', 'copies']))->toBe(['document' => PrintDocument::Receipt, 'copies' => 2]);
    });
    it('prints the receipt and the drawer pulse on the counter printer', function (): void {
        pay(paySentOrder(), [['method' => 'cash', 'amount' => '2000']])->assertOk();
        $sent = [];
        $transport = new class($sent) implements PrinterTransport
        {
            /** @param list<string> $sent */
            public function __construct(public array &$sent) {}

            public function send(Printer $printer, string $bytes): void
            {
                $this->sent[] = $bytes;
            }
        };

        foreach (PrintJob::query()->whereIn('document', ['drawer', 'receipt'])->orderBy('document')->get() as $job) {
            app()->call([new PrintDocumentJob($job->id), 'handle'], ['transport' => $transport]);
        }

        expect($sent)->toHaveCount(2)
            ->and($sent[0])->toContain('p')
            ->and($sent[1])->toContain('Receipt B01-001087')->toContain('TOTAL LKR')->toContain('1,534.00')
            ->toContain('Change')->toContain('466.00')->toContain('Thank you. Come again!')
            ->and(PrintJob::query()->where('status', 'done')->count())->toBe(2);
    });
});

describe('cash rounding', function (): void {
    it('rounds what cash pays, for cash payments only', function (): void {
        app(UpdateSetting::class)->handle('money.cash_rounding.enabled', true, SettingScope::Global, null, null);
        app(UpdateSetting::class)->handle('money.cash_rounding.step', 10, SettingScope::Global, null, null);

        $data = pay(paySentOrder(), [['method' => 'cash', 'amount' => '1530']])->assertOk()->json('data.receipt');

        expect($data)->toMatchArray(['total' => '1530.00', 'change' => '0.00'])
            ->and($data['paper']['rounding'])->toBe('-4.00')
            ->and(Payment::query()->sole()->rounding_amount)->toBe('-4.00');
    });

    it('leaves a card payment exact', function (): void {
        app(UpdateSetting::class)->handle('money.cash_rounding.enabled', true, SettingScope::Global, null, null);
        app(UpdateSetting::class)->handle('money.cash_rounding.step', 10, SettingScope::Global, null, null);

        expect(pay(paySentOrder(), [['method' => 'visa', 'amount' => '1534']])->assertOk()->json('data.receipt.total'))->toBe('1534.00');
    });
});

describe('split bill', function (): void {
    it('saves an equal split with the first part, rounding to the last guest, and pays the order with the last part', function (): void {
        $orderId = paySentOrder();
        $split = ['mode' => 'equal', 'guests' => 3];

        $first = pay($orderId, [['method' => 'cash', 'amount' => '511.33']], ['part' => 1, 'split' => $split, 'amount_due' => '511.33'])->assertOk()->json('data');

        expect($first['split']['parts'])->toBe([
            ['part' => 1, 'label' => 'Guest 1', 'amount' => '511.33', 'paid' => true],
            ['part' => 2, 'label' => 'Guest 2', 'amount' => '511.33', 'paid' => false],
            ['part' => 3, 'label' => 'Guest 3', 'amount' => '511.34', 'paid' => false],
        ])->and($first['order']['status'])->toBe('open')
            ->and($first['receipt']['paper']['part'])->toBe(['label' => 'Guest 1', 'amount' => '511.33'])
            ->and(BillSplit::query()->sole()->status)->toBe(BillSplitStatus::Locked);

        pay($orderId, [['method' => 'visa', 'amount' => '511.33']], ['part' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['part' => 'Guest 1 is already paid.']);
        pay($orderId, [['method' => 'cash', 'amount' => '600']], ['part' => 2])->assertOk();
        $last = pay($orderId, [['method' => 'visa', 'amount' => '511.34']], ['part' => 3])->assertOk()->json('data');

        expect($last['order']['status'])->toBe('paid')
            ->and(Receipt::query()->pluck('total')->all())->toBe(['511.33', '511.33', '511.34']);
    });

    it('splits by item in proportion to each guest\'s items', function (): void {
        $orderId = paySentOrder();
        [$hoppers, $coconut] = OrderLine::query()->where('order_id', $orderId)->orderBy('position')->pluck('id')->all();

        $data = pay($orderId, [['method' => 'cash', 'amount' => '1062']], ['part' => 1, 'split' => ['mode' => 'by_item', 'guests' => 2, 'assign' => [$hoppers => 0, $coconut => 1]]])
            ->assertOk()->json('data');

        expect(array_column($data['split']['parts'], 'amount'))->toBe(['1062.00', '472.00']);
    });

    it('needs every item given to a guest, and every guest an item', function (): void {
        $orderId = paySentOrder();
        [$hoppers, $coconut] = OrderLine::query()->where('order_id', $orderId)->orderBy('position')->pluck('id')->all();

        pay($orderId, [['method' => 'cash', 'amount' => '900']], ['part' => 1, 'split' => ['mode' => 'by_item', 'guests' => 2, 'assign' => [$hoppers => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['split.assign' => '1 item not given to a guest yet.']);
        pay($orderId, [['method' => 'cash', 'amount' => '900']], ['part' => 1, 'split' => ['mode' => 'by_item', 'guests' => 3, 'assign' => [$hoppers => 0, $coconut => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['split.assign' => SplitCalculator::EMPTY_GUEST]);
    });

    it('locks the bill once a part is paid: no discount, void or new item', function (): void {
        $orderId = paySentOrder();
        pay($orderId, [['method' => 'cash', 'amount' => '767']], ['part' => 1, 'split' => ['mode' => 'equal', 'guests' => 2]])->assertOk();
        $line = OrderLine::query()->where('order_id', $orderId)->first();

        payWrite('PUT', "orders/{$orderId}/discount", ['discount' => ['type' => 'percent', 'value' => 5]])
            ->assertUnprocessable()->assertJsonValidationErrors(['discount' => SplitLock::DISCOUNT]);
        payWrite('POST', "orders/{$orderId}/lines/{$line->id}/void", ['approval_id' => (string) Str::ulid()])
            ->assertUnprocessable()->assertJsonValidationErrors(['order' => SplitLock::VOID_LINE]);
        payWrite('POST', 'orders/send', [
            'order_id' => $orderId,
            'order_type' => 'takeaway',
            'lines' => [['id' => (string) Str::ulid(), 'menu_item_id' => ($this->item)('104'), 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lines' => SplitLock::ITEMS]);
    });

    it('asks for the part on a split bill', function (): void {
        $orderId = paySentOrder();
        pay($orderId, [['method' => 'cash', 'amount' => '767']], ['part' => 1, 'split' => ['mode' => 'equal', 'guests' => 2]])->assertOk();

        pay($orderId, [['method' => 'cash', 'amount' => '767']])
            ->assertUnprocessable()->assertJsonValidationErrors(['part' => 'This bill is split. Take each payment from the cart.']);
    });

    it('shows the split to any terminal that opens the order', function (): void {
        $orderId = paySentOrder();
        pay($orderId, [['method' => 'cash', 'amount' => '767']], ['part' => 1, 'split' => ['mode' => 'equal', 'guests' => 2]])->assertOk();

        $this->getJson("api/orders/{$orderId}", $this->cashier)->assertOk()
            ->assertJsonPath('data.split.parts.0.paid', true)
            ->assertJsonPath('data.split.parts.1.amount', '767.00');
    });
});

it('lists the active payment methods in chip order for the terminal', function (): void {
    PaymentMethod::query()->where('code', 'voucher')->update(['is_active' => false]);

    $methods = $this->getJson('api/payment-methods')->assertOk()->json('data');

    expect(array_column($methods, 'code'))->toBe(['cash', 'visa', 'master', 'amex', 'bank', 'cheque', 'room'])
        ->and($methods[0])->toBe(['code' => 'cash', 'name' => 'Cash', 'kind' => 'cash', 'reference_label' => null, 'allows_change' => true])
        ->and($methods[4]['reference_label'])->toBe('Transfer reference');
});
