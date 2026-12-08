<?php

use App\Core\Enums\TerminalKind;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Kds\Actions\AdvanceTicket;
use App\Modules\Kds\Events\TicketAdvanced;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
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
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class]);
    Queue::fake();
    $this->pos = Terminal::query()->where('code', 'POS-01')->sole();
    $this->kds = Terminal::factory()->create(['outlet_id' => $this->pos->outlet_id, 'kind' => TerminalKind::Kds, 'code' => 'KDS-01']);

    // A takeaway order: Egg Hoppers to the kitchen, King Coconut to the bar.
    Sanctum::actingAs($this->pos);
    $this->cashier = kdsSignIn($this->pos, 'cashier');
    $item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
    $this->postJson('api/orders/send', [
        'order_id' => (string) Str::ulid(),
        'order_type' => 'takeaway',
        'guest' => ['customer_name' => 'Nimal'],
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => $item('104'), 'quantity' => 2],
            ['id' => (string) Str::ulid(), 'menu_item_id' => $item('602'), 'quantity' => 1],
        ],
    ], [...$this->cashier, 'Idempotency-Key' => (string) Str::ulid()])->assertOk();
    $this->kot = KitchenTicket::query()->where('number', 'KOT-0001')->sole();
});

/** @return array<string, string> */
function kdsSignIn(Terminal $terminal, string $role): array
{
    $user = User::factory()->create(['pin' => '1234']);
    $user->assignRole($role);
    $user->outlets()->attach($terminal->outlet_id);

    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session')];
}

function advance(KitchenTicket $ticket, string $from, array $headers = []): TestResponse
{
    return test()->postJson("api/kds/tickets/{$ticket->id}/advance", ['from' => $from], [...$headers, 'Idempotency-Key' => (string) Str::ulid()]);
}

describe('the board', function (): void {
    it('lists the outlet\'s stations with their printers and every open ticket, oldest first', function (): void {
        Sanctum::actingAs($this->kds);

        $data = $this->getJson('api/kds/tickets')->assertOk()->json('data');

        expect(collect($data['stations'])->map(fn (array $s): array => [$s['code'], $s['name'], $s['printer']]))->toEqual(collect([
            ['kitchen', 'Kitchen', ['name' => 'Kitchen printer', 'address' => '192.168.1.51']],
            ['bar', 'Bar', ['name' => 'Bar printer', 'address' => '192.168.1.52']],
        ]))
            ->and(collect($data['tickets'])->pluck('number')->all())->toBe(['KOT-0001', 'BOT-0001'])
            ->and($data['tickets'][0])->toMatchArray([
                'status' => 'new',
                'is_void' => false,
                'label' => 'Takeaway Nimal',
                'type_label' => 'Takeaway',
                'lines' => [['quantity' => 2, 'name' => 'Egg Hoppers (2)', 'options' => [], 'note' => null]],
            ]);
    });

    it('leaves out served tickets and stations without a screen', function (): void {
        $this->kot->forceFill(['status' => TicketStatus::Served])->save();
        Station::query()->where('code', 'bar')->update(['has_display' => false]);
        Sanctum::actingAs($this->kds);

        $data = $this->getJson('api/kds/tickets')->json('data');

        expect(collect($data['stations'])->pluck('code')->all())->toBe(['kitchen'])
            ->and($data['tickets'])->toBe([]);
    });

    it('opens on a POS only for signed-in staff who use the POS', function (): void {
        $this->getJson('api/kds/tickets')->assertUnauthorized();
        $this->getJson('api/kds/tickets', $this->cashier)->assertOk();
        $this->getJson('api/kds/tickets', kdsSignIn($this->pos, 'reception'))->assertForbidden();
    });
});

describe('the card\'s button', function (): void {
    it('goes Start preparing → Mark ready → Served, stamping each step and telling the other screens', function (): void {
        Event::fake([TicketAdvanced::class]);
        Sanctum::actingAs($this->kds);

        advance($this->kot, 'new')->assertOk()->assertJsonPath('data.status', 'preparing');
        advance($this->kot, 'preparing')->assertOk()->assertJsonPath('data.status', 'ready');
        advance($this->kot, 'ready')->assertOk()->assertJsonPath('data.status', 'served');

        $kot = $this->kot->fresh();
        expect($kot->status)->toBe(TicketStatus::Served)
            ->and([$kot->started_at, $kot->ready_at, $kot->served_at])->each->not->toBeNull();
        Event::assertDispatchedTimes(TicketAdvanced::class, 3);
        Event::assertDispatched(TicketAdvanced::class, fn (TicketAdvanced $e): bool => $e->ticketId === $this->kot->id && $e->status === 'served');
    });

    it('acknowledges a void ticket in one step', function (): void {
        $this->kot->forceFill(['kind' => TicketKind::Void])->save();
        Sanctum::actingAs($this->kds);

        advance($this->kot, 'new')->assertOk()->assertJsonPath('data.status', 'acknowledged');
    });

    it('refuses a step another screen already took', function (): void {
        Sanctum::actingAs($this->kds);
        advance($this->kot, 'new')->assertOk();

        advance($this->kot, 'new')->assertUnprocessable()->assertJsonPath('message', AdvanceTicket::STALE);
        advance($this->kot, 'preparing')->assertOk();
    });

    it('logs who moved it, from which screen', function (): void {
        advance($this->kot, 'new', $this->cashier)->assertOk();

        $log = Activity::query()->where('log_name', 'kitchen')->where('event', 'ticket_advanced')->sole();
        expect($log->subject_id)->toBe($this->kot->id)
            ->and($log->causer_id)->not->toBeNull()
            ->and($log->properties->all())->toEqual(['from' => 'new', 'to' => 'preparing', 'terminal' => 'POS-01']);
    });

    it('does not move another outlet\'s ticket', function (): void {
        $other = Terminal::factory()->create(['kind' => TerminalKind::Kds]);
        Sanctum::actingAs($other);

        advance($this->kot, 'new')->assertNotFound();
        expect($this->kot->fresh()->status)->toBe(TicketStatus::New);
    });
});
