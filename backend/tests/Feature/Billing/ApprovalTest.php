<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Actions\GrantApproval;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Models\Approval;
use App\Modules\Billing\Models\Reason;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Models\Order;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, ReasonSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->manager = approvalStaff($this->terminal, 'manager', 'Ruwan Silva', '5555');
    $this->cashier = approvalStaff($this->terminal, 'cashier', 'Nimali Perera', '1111');
    $this->asCashier = approvalHeaders($this->cashier, '1111');
    $this->reason = fn (string $label): string => Reason::query()->where('label', $label)->value('id');
});

function approvalStaff(Terminal $terminal, string $role, string $name, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin, 'name' => $name, 'short_name' => explode(' ', $name)[0]]);
    $user->assignRole($role);
    $user->outlets()->attach($terminal->outlet_id);

    return $user;
}

/** @return array<string, string> */
function approvalHeaders(User $user, string $pin): array
{
    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => $pin])->json('data.session')];
}

function askApproval(array $body, ?array $headers = null): TestResponse
{
    return test()->postJson('api/approvals', [
        'action' => 'void_order',
        'order_id' => (string) Str::ulid(),
        'reason_id' => (test()->reason)('Customer left'),
        ...$body,
    ], $headers ?? test()->asCashier);
}

/** Sends one dish on a new takeaway order; returns [order id, line id]. */
function approvalSentOrder(): array
{
    $orderId = (string) Str::ulid();
    $lineId = (string) Str::ulid();
    test()->postJson('api/orders/send', [
        'order_id' => $orderId,
        'order_type' => 'takeaway',
        'lines' => [['id' => $lineId, 'menu_item_id' => MenuItem::query()->where('code', '104')->value('id'), 'quantity' => 2]],
    ], [...test()->asCashier, 'Idempotency-Key' => (string) Str::ulid()])->assertOk();

    return [$orderId, $lineId];
}

it('seeds the prototype\'s reason chips for each dialog', function (): void {
    $chips = $this->getJson('api/reasons')->assertOk()->json('data');

    expect(collect($chips['discount'])->pluck('label')->all())->toBe(['Regular guest', 'Service complaint', 'Staff meal', 'Manager offer'])
        ->and(collect($chips['void_line'])->pluck('label')->all())->toBe(['Customer changed mind', 'Wrong item entered', 'Out of stock'])
        ->and(collect($chips['void_order'])->pluck('label')->all())->toBe(['Customer left', 'Entered by mistake', 'Kitchen could not make it']);
});

it('leaves switched-off reasons out of the chips', function (): void {
    Reason::query()->where('label', 'Staff meal')->update(['is_active' => false]);

    expect(collect($this->getJson('api/reasons')->json('data.discount'))->pluck('label'))->not->toContain('Staff meal');
});

describe('a manager\'s PIN', function (): void {
    it('approves, naming who asked, who approved and why', function (): void {
        $orderId = (string) Str::ulid();

        $response = askApproval(['order_id' => $orderId, 'pin' => '5555', 'amount' => '4562.00'])->assertCreated();

        expect($response->json('data.approved_by.name'))->toBe('Ruwan')
            ->and($response->json('data.reason'))->toBe('Customer left');
        $approval = Approval::query()->sole();
        expect($approval->action)->toBe(ApprovalAction::VoidOrder)
            ->and($approval->only(['approvable_type', 'approvable_id', 'requested_by', 'approved_by', 'terminal_id', 'reason_text', 'amount']))->toBe([
                'approvable_type' => 'order', 'approvable_id' => $orderId, 'requested_by' => $this->cashier->id,
                'approved_by' => $this->manager->id, 'terminal_id' => $this->terminal->id, 'reason_text' => 'Customer left', 'amount' => '4562.00',
            ]);
    });

    it('refuses a wrong PIN and logs it', function (): void {
        askApproval(['pin' => '9999'])->assertUnprocessable()->assertJsonValidationErrors(['pin' => GrantApproval::WRONG_PIN]);

        expect(Approval::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'approval-pin-wrong')->count())->toBe(1);
    });

    it('treats the PIN of someone who can\'t approve as wrong, without saying whose it is', function (): void {
        approvalStaff($this->terminal, 'cashier', 'Dilani Fernando', '2222');

        askApproval(['pin' => '2222'])->assertUnprocessable()->assertJsonValidationErrors(['pin' => GrantApproval::WRONG_PIN]);
    });

    it('treats a switched-off manager\'s PIN as wrong', function (): void {
        $this->manager->forceFill(['is_active' => false])->save();

        askApproval(['pin' => '5555'])->assertUnprocessable()->assertJsonValidationErrors(['pin' => GrantApproval::WRONG_PIN]);
    });

    it('locks the terminal out after too many wrong PINs, even for the right one', function (): void {
        app(UpdateSetting::class)->handle('security.pin_max_attempts', 3, SettingScope::Global, null, null);

        foreach (range(1, 3) as $try) {
            askApproval(['pin' => '9999'])->assertUnprocessable();
        }

        askApproval(['pin' => '5555'])->assertStatus(423)->assertJsonValidationErrors('pin');
    });
});

describe('approving it yourself', function (): void {
    it('lets a signed-in manager approve without a PIN', function (): void {
        $response = askApproval([], approvalHeaders($this->manager, '5555'))->assertCreated();

        expect($response->json('data.approved_by.name'))->toBe('Ruwan')
            ->and(Approval::query()->sole()->only(['requested_by', 'approved_by']))->toBe(['requested_by' => $this->manager->id, 'approved_by' => $this->manager->id]);
    });

    it('refuses a cashier', function (): void {
        askApproval([])->assertUnprocessable()->assertJsonValidationErrors(['pin' => GrantApproval::NOT_MANAGER]);
    });
});

describe('what is approved', function (): void {
    it('needs a reason from the dialog\'s own chips', function (): void {
        askApproval(['pin' => '5555', 'reason_id' => ($this->reason)('Staff meal')])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason_id' => 'Pick a reason.']);

        Reason::query()->where('label', 'Customer left')->update(['is_active' => false]);
        askApproval(['pin' => '5555'])->assertUnprocessable()->assertJsonValidationErrors('reason_id');
    });

    it('takes a sent line\'s void amount from the server', function (): void {
        [$orderId, $lineId] = approvalSentOrder();

        askApproval(['action' => 'void_line', 'order_id' => $orderId, 'line_id' => $lineId, 'pin' => '5555', 'reason_id' => ($this->reason)('Out of stock'), 'amount' => '1'])
            ->assertCreated();

        expect(Approval::query()->sole()->only(['approvable_type', 'approvable_id', 'amount']))
            ->toBe(['approvable_type' => 'order_line', 'approvable_id' => $lineId, 'amount' => '900.00']);
    });

    it('refuses a line void for a line that was not sent', function (): void {
        [$orderId] = approvalSentOrder();

        askApproval(['action' => 'void_line', 'order_id' => $orderId, 'line_id' => (string) Str::ulid(), 'pin' => '5555', 'reason_id' => ($this->reason)('Out of stock')])
            ->assertUnprocessable()->assertJsonValidationErrors(['line_id' => 'This item was not sent. Remove it instead.']);
    });

    it('takes an order void\'s amount from the server\'s total', function (): void {
        [$orderId] = approvalSentOrder();

        askApproval(['order_id' => $orderId, 'pin' => '5555', 'amount' => '1'])->assertCreated();

        expect(Approval::query()->sole()->amount)->toBe('1062.00'); // 2 × 450 + VAT 18%
    });

    it('keeps a discount\'s type and value, for the line or the order', function (): void {
        $lineId = (string) Str::ulid();

        askApproval(['action' => 'discount', 'line_id' => $lineId, 'pin' => '5555', 'reason_id' => ($this->reason)('Service complaint'), 'discount' => ['type' => 'percent', 'value' => 15]])
            ->assertCreated();
        askApproval(['action' => 'discount', 'line_id' => $lineId, 'pin' => '5555', 'reason_id' => ($this->reason)('Service complaint'), 'discount' => ['type' => 'amount', 'value' => 500]])
            ->assertUnprocessable()->assertJsonValidationErrors('discount.type');

        expect(Approval::query()->sole()->only(['approvable_type', 'approvable_id', 'details']))
            ->toBe(['approvable_type' => 'order_line', 'approvable_id' => $lineId, 'details' => ['type' => 'percent', 'value' => '15.00']]);
    });

    it('refuses an order that is no longer open', function (): void {
        [$orderId] = approvalSentOrder();
        Order::query()->whereKey($orderId)->update(['status' => 'paid']);

        askApproval(['order_id' => $orderId, 'pin' => '5555'])->assertUnprocessable()->assertJsonValidationErrors('order_id');
    });
});

it('needs a signed-in person', function (): void {
    $this->postJson('api/approvals', ['action' => 'void_order', 'order_id' => (string) Str::ulid(), 'reason_id' => ($this->reason)('Customer left'), 'pin' => '5555'])
        ->assertUnauthorized();
});
