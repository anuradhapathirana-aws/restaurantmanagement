<?php

use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Reason;
use App\Modules\Billing\Support\AdvancePaper;
use App\Modules\Billing\Support\BillPaper;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Transport\PrinterTransport;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\ReservationTable;
use App\Modules\Tables\Models\TableReservation;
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
 * Spec §8 on the server: table reservations with an advance. Numbers start where the prototype's
 * do (RS-0012, ADV-000231, CoreSeeder). The clock stands at 12:00 on
 * 9 Dec 2026 (Asia/Colombo); bookings default to 20:00 tonight, held 2 hours either side.
 * The sample dine-in order (2 × Egg Hoppers + 1 × King Coconut) totals 1,687.40.
 */
beforeEach(function (): void {
    $this->travelTo(now()->setTimezone('Asia/Colombo')->setDate(2026, 12, 9)->setTime(12, 0));
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, TableSeeder::class, ReasonSeeder::class, PaymentMethodSeeder::class]);
    Queue::fake();
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($this->terminal);
    $this->cashierUser = resvStaff('cashier', 'Nimali Perera', '1111');
    $this->cashier = resvHeaders($this->cashierUser, '1111');
    resvWrite('POST', 'shifts', ['opening_float' => '5000'])->assertCreated();
});

function resvStaff(string $role, string $name, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin, 'name' => $name, 'short_name' => explode(' ', $name)[0]]);
    $user->assignRole($role);
    $user->outlets()->attach(test()->terminal->outlet_id);

    return $user;
}

/** @return array<string, string> */
function resvHeaders(User $user, string $pin): array
{
    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => $pin])->json('data.session')];
}

function resvWrite(string $method, string $uri, array $body = [], ?array $headers = null, ?string $key = null): TestResponse
{
    return test()->json($method, "api/{$uri}", $body, [...($headers ?? test()->cashier), 'Idempotency-Key' => $key ?? (string) Str::ulid()]);
}

function resvTable(string $code): string
{
    return DiningTable::query()->where('code', $code)->value('id');
}

/** A valid booking: Perera, 4 guests tonight at 20:00 on P1, LKR 4,000 in cash. */
function resvBody(array $overrides = []): array
{
    return [
        'name' => 'Perera',
        'phone' => '077 123 4567',
        'date' => '2026-12-09',
        'time' => '20:00',
        'guests' => 4,
        'table_ids' => [resvTable('P1')],
        'note' => 'Anniversary, cake at 21:00',
        'advance' => '4000',
        'method' => 'cash',
        ...$overrides,
    ];
}

function resvBook(array $overrides = [], ?array $headers = null): TestResponse
{
    return resvWrite('POST', 'reservations', resvBody($overrides), $headers);
}

function resvBooked(array $overrides = []): TableReservation
{
    return TableReservation::query()->findOrFail(resvBook($overrides)->assertCreated()->json('data.reservation.id'));
}

function resvFloorTable(string $code): array
{
    $tables = collect(test()->getJson('api/tables', test()->cashier)->assertOk()->json('data.sections'))->flatMap(fn (array $s) => $s['tables']);

    return $tables->firstWhere('code', $code);
}

/** Sends the sample dishes on an order already on the server. */
function resvSend(string $orderId): void
{
    $item = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');
    resvWrite('POST', 'orders/send', [
        'order_id' => $orderId,
        'order_type' => 'dine_in',
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => $item('104'), 'quantity' => 2],
            ['id' => (string) Str::ulid(), 'menu_item_id' => $item('602'), 'quantity' => 1],
        ],
    ])->assertOk();
}

/** A manager's approval to refund this advance; returns its id. */
function resvApproveRefund(Advance $advance, string $reason = 'Hotel cancelled'): string
{
    resvStaff('manager', 'Ruwan Silva', '5555');
    $reasonId = Reason::query()->where('context', 'reservation_cancel')->where('label', $reason)->value('id');

    return test()->postJson('api/approvals', ['action' => 'refund_advance', 'advance_id' => $advance->id, 'reason_id' => $reasonId, 'pin' => '5555'], test()->cashier)
        ->assertCreated()->json('data.id');
}

describe('booking', function (): void {
    it('books the tables, takes the advance and prints its receipt', function (): void {
        $data = resvBook(['table_ids' => [resvTable('T3'), resvTable('T4')], 'guests' => 8, 'advance' => '8000'])->assertCreated()->json('data');

        $reservation = TableReservation::query()->sole();
        $advance = Advance::query()->sole();
        expect($data['reservation'])->toMatchArray(['number' => 'RS-0012', 'status' => 'booked', 'time' => '20:00', 'guests' => 8, 'name' => 'Perera', 'booked_by' => 'Nimali'])
            ->and(collect($data['reservation']['tables'])->pluck('code')->all())->toBe(['T3', 'T4'])
            ->and($data['reservation']['advance'])->toMatchArray(['number' => 'ADV-000231', 'amount' => '8000.00', 'method' => 'cash', 'status' => 'held'])
            ->and($reservation->guest_privacy)->toBe(GuestPrivacy::NotSaved)
            ->and($reservation->customer_id)->toBeNull()
            ->and($advance->advanceable->is($reservation))->toBeTrue()
            ->and($advance->shift_id)->not->toBeNull()
            ->and(ReservationTable::query()->where('dining_table_id', resvTable('T3'))->sole()->only(['hold_from', 'hold_until']))
            ->toEqual(['hold_from' => now()->setTime(18, 0), 'hold_until' => now()->setTime(22, 0)])
            ->and(PrintJob::query()->orderBy('document')->pluck('document')->all())->toBe([PrintDocument::AdvanceReceipt, PrintDocument::Drawer])
            ->and(Activity::query()->where('event', 'reservation_booked')->sole()->properties['advance'])->toBe('ADV-000231');
    });

    it('fills the advance receipt as the prototype prints it', function (): void {
        $paper = resvBook()->json('data.paper');

        expect($paper)->toMatchArray([
            'number' => 'ADV-000231',
            'rows' => [['Reservation', 'RS-0012'], ['Guest', 'Perera'], ['Phone', '077 123 4567'], ['Date', 'Wed 9 Dec'], ['Time', '20:00'], ['Guests', '4'], ['Table', 'P1']],
            'amount' => '4000.00',
            'method' => 'Cash',
            'note' => 'The advance is deducted from your final bill. Cancel at least 24 hours before for a full refund.',
            'taken' => 'Taken by Nimali, 12:00',
        ]);
    });

    it('refuses a booking with the prototype\'s messages, in its order', function (array $overrides, string $field, string $message): void {
        resvBook($overrides)->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
        expect(TableReservation::query()->count())->toBe(0)->and(Advance::query()->count())->toBe(0);
    })->with([
        'no name' => [['name' => '  ', 'phone' => ''], 'name', 'Enter the guest name.'],
        'short phone' => [['phone' => '0771 23', 'table_ids' => []], 'phone', 'Enter a phone number so the guest can be reached.'],
        'no table' => [['table_ids' => []], 'table_ids', 'Choose a table.'],
        'too few seats' => [['guests' => 6], 'table_ids', 'The selected tables seat 4. Add a table for 6 guests.'],
        'time passed' => [['time' => '11:00'], 'time', 'That time has already passed today.'],
        'no advance' => [['advance' => '0'], 'advance', 'Enter the advance amount.'],
        'off the slots' => [['time' => '20:15'], 'time', 'Choose a time from the list.'],
        'after the last slot' => [['time' => '23:00'], 'time', 'Choose a time from the list.'],
        'voucher advance' => [['method' => 'voucher'], 'method', 'This payment method can\'t be used for an advance.'],
    ]);

    it('allows a booking up to 30 minutes late, as the prototype', function (): void {
        resvBook(['time' => '11:30'])->assertCreated();
    });

    it('holds a table 2 hours either side', function (): void {
        resvBook();

        resvBook(['time' => '21:30'])->assertUnprocessable()->assertJsonValidationErrors(['table_ids' => 'A selected table is already reserved around this time.']);
        resvBook(['time' => '18:30'])->assertUnprocessable();
        resvBook(['time' => '22:00'])->assertCreated();
        resvBook(['time' => '18:00'])->assertCreated();
        resvBook(['date' => '2026-12-10'])->assertCreated();
    });

    it('frees the hold when the booking is cancelled', function (): void {
        $first = resvBooked();
        resvWrite('POST', "reservations/{$first->id}/cancel", ['refund' => false])->assertOk();

        resvBook()->assertCreated();
    });

    it('books a table that is busy now, for later', function (): void {
        resvWrite('POST', 'tables/'.resvTable('P1').'/seat')->assertCreated();

        resvBook()->assertCreated();
    });

    it('saves the guest to the guest list only when asked', function (): void {
        resvBook(['save_guest' => true]);

        $reservation = TableReservation::query()->sole();
        expect($reservation->guest_privacy)->toBe(GuestPrivacy::Saved)
            ->and(Customer::query()->sole()->only(['name', 'phone', 'phone_normalized']))->toBe(['name' => 'Perera', 'phone' => '077 123 4567', 'phone_normalized' => '+94771234567'])
            ->and($reservation->customer_id)->toBe(Customer::query()->value('id'));
    });

    it('needs an open shift to take the advance', function (): void {
        $user = resvStaff('manager', 'Ruwan Silva', '5555');
        $manager = resvHeaders($user, '5555');
        $till = Terminal::factory()->create(['outlet_id' => $this->terminal->outlet_id]);
        Sanctum::actingAs($till);
        $manager = resvHeaders($user, '5555');

        resvBook([], $manager)->assertUnprocessable()->assertJsonValidationErrors(['advance' => 'Open a shift before taking an advance. Lock the terminal and sign in again.']);
    });

    it('gives the first answer again for a repeated request', function (): void {
        $key = (string) Str::ulid();
        $first = resvWrite('POST', 'reservations', resvBody(), key: $key)->assertCreated()->json('data.reservation.number');
        $again = resvWrite('POST', 'reservations', resvBody(), key: $key)->json('data.reservation.number');

        expect($again)->toBe($first)->and(TableReservation::query()->count())->toBe(1);
    });

    it('lists booked reservations from today on, soonest first', function (): void {
        resvBook(['date' => '2026-12-10', 'time' => '13:00', 'table_ids' => [resvTable('P5')], 'guests' => 6]);
        resvBook(['time' => '19:30']);
        $gone = resvBooked(['time' => '20:30', 'table_ids' => [resvTable('T3')]]);
        resvWrite('POST', "reservations/{$gone->id}/no-show")->assertOk();

        $list = $this->getJson('api/reservations', $this->cashier)->assertOk()->json('data');

        expect(collect($list)->map(fn (array $r): string => "{$r['date']} {$r['time']}")->all())->toBe(['2026-12-09 19:30', '2026-12-10 13:00']);
    });
});

describe('the floor plan', function (): void {
    it('shows today\'s bookings on their tables, not tomorrow\'s', function (): void {
        resvBook(['time' => '19:30', 'advance' => '5000']);
        resvBook(['date' => '2026-12-10', 'table_ids' => [resvTable('P2')]]);

        expect(resvFloorTable('P1')['reserved'])->toMatchArray(['number' => 'RS-0012', 'time' => '19:30', 'name' => 'Perera', 'guests' => 4, 'advance' => '5000.00'])
            ->and(resvFloorTable('P2')['reserved'])->toBeNull();
    });

    it('keeps a reserved table from walk-ins, a move and a merge', function (): void {
        resvBook();
        $orderId = resvWrite('POST', 'tables/'.resvTable('T2').'/seat')->assertCreated()->json('data.id');

        resvWrite('POST', 'tables/'.resvTable('P1').'/seat')->assertUnprocessable()->assertJsonValidationErrors(['tables' => 'Table P1 is no longer free.']);
        resvWrite('POST', "orders/{$orderId}/move-table", ['table_id' => resvTable('P1')])->assertUnprocessable();
        resvWrite('POST', 'tables/merge', ['table_ids' => [resvTable('T2'), resvTable('P1')]])->assertUnprocessable()
            ->assertJsonValidationErrors(['tables' => 'P1 is reserved. Seat the reservation first.']);
    });
});

describe('seating the guests', function (): void {
    it('opens a dine-in order on the booked tables with the guest and the advance', function (): void {
        $reservation = resvBooked(['table_ids' => [resvTable('T3'), resvTable('T4')], 'guests' => 8, 'advance' => '1000']);

        $order = resvWrite('POST', "reservations/{$reservation->id}/seat")->assertCreated()->json('data');

        $model = Order::query()->findOrFail($order['id']);
        expect($order)->toMatchArray(['order_type' => 'dine_in', 'guests' => 8, 'advance' => ['number' => 'ADV-000231', 'amount' => '1000.00', 'reservation_id' => $reservation->id, 'reservation' => 'RS-0012']])
            ->and($model->only(['customer_name', 'customer_phone', 'note']))->toBe(['customer_name' => 'Perera', 'customer_phone' => '077 123 4567', 'note' => 'Anniversary, cake at 21:00'])
            ->and($reservation->refresh()->status)->toBe(ReservationStatus::Seated)
            ->and($reservation->seated_order_id)->toBe($model->id)
            ->and(DiningTable::query()->whereIn('code', ['T3', 'T4'])->pluck('status')->unique()->all())->toBe([TableStatus::Occupied])
            ->and(resvFloorTable('T3')['reserved'])->toBeNull();

        resvSend($model->id);
        expect(Order::query()->findOrFail($model->id)->only(['total', 'balance_due']))->toBe(['total' => '1687.40', 'balance_due' => '687.40']);
    });

    it('refuses another day\'s booking and an occupied table', function (): void {
        $tomorrow = resvBooked(['date' => '2026-12-10']);
        resvWrite('POST', "reservations/{$tomorrow->id}/seat")->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation' => 'This booking is for another day. Seat the guests on the day.']);

        resvWrite('POST', 'tables/'.resvTable('T3').'/seat')->assertCreated();
        $tonight = resvBooked(['table_ids' => [resvTable('T3')]]);
        resvWrite('POST', "reservations/{$tonight->id}/seat")->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation' => 'Table T3 is occupied right now. Seat the guests when it is free, or move the booking to another table.']);
    });

    it('takes the balance, uses the advance and completes the booking', function (): void {
        $reservation = resvBooked(['advance' => '1000']);
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
        resvSend($orderId);

        $paper = app(BillPaper::class)->for(Order::query()->findOrFail($orderId), $this->terminal, $this->cashierUser);
        expect($paper['advance'])->toBe(['number' => 'ADV-000231', 'amount' => '1000.00', 'returned' => null])->and($paper['balance'])->toBe('687.40');

        resvWrite('POST', "orders/{$orderId}/payments", ['tenders' => [['method' => 'cash', 'amount' => '700']], 'amount_due' => '687.40'])->assertOk()
            ->assertJsonPath('data.receipt.change', '12.60');

        $advance = Advance::query()->sole();
        expect($reservation->refresh()->status)->toBe(ReservationStatus::Completed)
            ->and($advance->status)->toBe(AdvanceStatus::Used)
            ->and($advance->used_at)->not->toBeNull()
            ->and($advance->settled_shift_id)->toBe($advance->shift_id)
            ->and($advance->returned_amount)->toBe('0.00');
    });

    it('closes a bill the advance covers with no tenders and returns the rest in cash', function (): void {
        $reservation = resvBooked(['advance' => '5000']);
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
        resvSend($orderId);
        $drawers = PrintJob::query()->where('document', PrintDocument::Drawer)->count();

        resvWrite('POST', "orders/{$orderId}/payments", ['tenders' => [], 'amount_due' => '0.00'])->assertOk()
            ->assertJsonPath('data.receipt.total', '0.00')
            ->assertJsonPath('data.receipt.paper.advance', ['number' => 'ADV-000231', 'amount' => '5000.00', 'returned' => '3312.60'])
            ->assertJsonPath('data.receipt.paper.balance', '0.00');

        $advance = Advance::query()->sole();
        expect(Order::query()->findOrFail($orderId)->status)->toBe(OrderStatus::Paid)
            ->and($reservation->refresh()->status)->toBe(ReservationStatus::Completed)
            ->and($advance->only(['status', 'returned_amount']))->toBe(['status' => AdvanceStatus::Used, 'returned_amount' => '3312.60'])
            ->and($advance->settled_by)->toBe($this->cashierUser->id)
            ->and(PrintJob::query()->where('document', PrintDocument::Drawer)->count())->toBe($drawers + 1)
            ->and(Activity::query()->where('event', 'advance_used')->sole()->properties->get('returned'))->toBe('3312.60');
    });

    it('returns the rest of a card advance without opening the drawer', function (): void {
        $reservation = resvBooked(['advance' => '5000', 'method' => 'visa']);
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
        resvSend($orderId);
        $drawers = PrintJob::query()->where('document', PrintDocument::Drawer)->count();

        resvWrite('POST', "orders/{$orderId}/payments", ['tenders' => []])->assertOk();

        expect(Advance::query()->sole()->returned_amount)->toBe('3312.60')
            ->and(PrintJob::query()->where('document', PrintDocument::Drawer)->count())->toBe($drawers);
    });

    it('still asks how the guest pays when a balance is left', function (): void {
        $reservation = resvBooked(['advance' => '1000']);
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
        resvSend($orderId);

        resvWrite('POST', "orders/{$orderId}/payments", ['tenders' => []])->assertUnprocessable()
            ->assertJsonValidationErrors(['tenders' => 'Choose how the guest pays.']);
        resvWrite('POST', "orders/{$orderId}/payments", [])->assertUnprocessable()
            ->assertJsonValidationErrors(['tenders' => 'Choose how the guest pays.']);
        expect(Advance::query()->sole()->status)->toBe(AdvanceStatus::Held);
    });

    it('puts the booking back to Reserved when its order is voided', function (): void {
        $reservation = resvBooked();
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
        resvSend($orderId);
        resvStaff('manager', 'Ruwan Silva', '5555');
        $approval = $this->postJson('api/approvals', ['action' => 'void_order', 'order_id' => $orderId, 'reason_id' => Reason::query()->where('context', 'void_order')->value('id'), 'pin' => '5555'], $this->cashier)->json('data.id');

        resvWrite('POST', "orders/{$orderId}/void", ['approval_id' => $approval])->assertOk();

        expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked)
            ->and($reservation->seated_order_id)->toBeNull()
            ->and(Advance::query()->sole()->only(['status', 'used_on_order_id']))->toBe(['status' => AdvanceStatus::Held, 'used_on_order_id' => null])
            ->and(resvFloorTable('P1')['reserved']['number'])->toBe('RS-0012');
    });

    it('puts the booking back to Reserved when its empty table is released', function (): void {
        $reservation = resvBooked();
        $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');

        resvWrite('POST', "orders/{$orderId}/release")->assertOk()->assertJson(['data' => ['tables' => 'P1', 'reservation' => 'RS-0012']]);

        expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked)
            ->and(Order::query()->findOrFail($orderId)->status)->toBe(OrderStatus::Closed);
    });
});

describe('ending a booking', function (): void {
    it('marks a no-show: the advance is kept and the table is free', function (): void {
        $reservation = resvBooked();

        resvWrite('POST', "reservations/{$reservation->id}/no-show")->assertOk()->assertJsonPath('data.status', 'no_show');

        expect(Advance::query()->sole()->status)->toBe(AdvanceStatus::Kept)
            ->and(Advance::query()->sole()->settled_shift_id)->not->toBeNull()
            ->and(resvFloorTable('P1')['reserved'])->toBeNull();
    });

    it('marks no-shows only on the day', function (): void {
        $reservation = resvBooked(['date' => '2026-12-10']);

        resvWrite('POST', "reservations/{$reservation->id}/no-show")->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation' => 'Only today\'s bookings can be marked as no-show.']);
    });

    it('cancels keeping the advance as a fee', function (): void {
        $reservation = resvBooked();

        resvWrite('POST', "reservations/{$reservation->id}/cancel", ['refund' => false])->assertOk()
            ->assertJson(['data' => ['reservation' => ['status' => 'cancelled'], 'approved_by' => null]]);

        expect(Advance::query()->sole()->status)->toBe(AdvanceStatus::Kept);
    });

    it('refunds only with a manager\'s approval for this advance', function (): void {
        $reservation = resvBooked();
        $other = resvBooked(['table_ids' => [resvTable('P2')]]);

        resvWrite('POST', "reservations/{$reservation->id}/cancel", ['refund' => true])->assertUnprocessable()
            ->assertJsonValidationErrors(['approval_id' => 'This needs a manager\'s approval. Ask a manager again.']);
        $forOther = resvApproveRefund(Advance::query()->whereMorphedTo('advanceable', $other)->sole());
        resvWrite('POST', "reservations/{$reservation->id}/cancel", ['refund' => true, 'approval_id' => $forOther])->assertUnprocessable();

        expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked);
    });

    it('refunds the advance by the method it was taken by', function (): void {
        $reservation = resvBooked();
        $advance = Advance::query()->sole();
        $approval = resvApproveRefund($advance);
        PrintJob::query()->delete();

        resvWrite('POST', "reservations/{$reservation->id}/cancel", ['refund' => true, 'approval_id' => $approval])->assertOk()
            ->assertJson(['data' => ['reservation' => ['status' => 'cancelled'], 'approved_by' => 'Ruwan']]);

        expect($advance->refresh()->status)->toBe(AdvanceStatus::Refunded)
            ->and($advance->refund_approval_id)->toBe($approval)
            ->and($reservation->refresh()->close_reason_id)->toBe(Reason::query()->where('label', 'Hotel cancelled')->value('id'))
            ->and(PrintJob::query()->pluck('document')->all())->toBe([PrintDocument::Drawer]);
    });
});

describe('changing tables and walk-ins', function (): void {
    it('moves the booking to other tables, leaving its own hold out of the clash', function (): void {
        $reservation = resvBooked(['table_ids' => [resvTable('T3')]]);

        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => [resvTable('T3'), resvTable('T6')]])->assertOk();
        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => [resvTable('T5')]])->assertOk();

        expect($reservation->heldTables()->pluck('code')->all())->toBe(['T5'])
            ->and(resvFloorTable('T3')['reserved'])->toBeNull()
            ->and(resvFloorTable('T5')['reserved']['number'])->toBe('RS-0012');
    });

    it('checks the new tables as a booking does', function (): void {
        $reservation = resvBooked(['table_ids' => [resvTable('T3')]]);
        resvBook(['table_ids' => [resvTable('T5')]]);

        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => []])->assertJsonValidationErrors(['table_ids' => 'Choose a table.']);
        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => [resvTable('T1')]])
            ->assertJsonValidationErrors(['table_ids' => 'The selected tables seat 2. Add a table for 4 guests.']);
        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => [resvTable('T5')]])
            ->assertJsonValidationErrors(['table_ids' => 'A selected table is already reserved around this time.']);
    });

    it('gives a reserved table to a walk-in; the booking needs a new one', function (): void {
        $reservation = resvBooked();

        $data = resvWrite('POST', "reservations/{$reservation->id}/walk-in", ['table_id' => resvTable('P1')])->assertCreated()->json('data');

        expect($data['order']['order_type'])->toBe('dine_in')
            ->and($data['reservation']['tables'])->toBe([])
            ->and(resvFloorTable('P1')['order']['number'])->toBe($data['order']['number'])
            ->and($reservation->refresh()->status)->toBe(ReservationStatus::Booked);
    });
});

describe('who may do what', function (): void {
    it('lets a waiter seat and reprint, but not book, cancel or change tables', function (): void {
        $reservation = resvBooked();
        $waiter = resvHeaders(resvStaff('waiter', 'Kasun Jayawardena', '3333'), '3333');

        resvBook([], $waiter)->assertForbidden();
        resvWrite('POST', "reservations/{$reservation->id}/cancel", ['refund' => false], $waiter)->assertForbidden();
        resvWrite('POST', "reservations/{$reservation->id}/no-show", [], $waiter)->assertForbidden();
        resvWrite('PUT', "reservations/{$reservation->id}/tables", ['table_ids' => [resvTable('P2')]], $waiter)->assertForbidden();
        resvWrite('POST', "reservations/{$reservation->id}/advance-receipt", [], $waiter)->assertOk()->assertJsonPath('data.paper.number', 'ADV-000231');
        resvWrite('POST', "reservations/{$reservation->id}/seat", [], $waiter)->assertCreated();
    });

    it('keeps another outlet\'s booking out of reach', function (): void {
        $reservation = resvBooked();
        TableReservation::query()->whereKey($reservation->id)->update(['outlet_id' => Outlet::factory()->create()->id]);

        resvWrite('POST', "reservations/{$reservation->id}/seat")->assertUnprocessable();
        resvWrite('POST', "reservations/{$reservation->id}/advance-receipt")->assertNotFound();
    });
});

it('prints the advance receipt, and the advance on the paid bill', function (): void {
    $reservation = resvBooked(['advance' => '1000']);
    $orderId = resvWrite('POST', "reservations/{$reservation->id}/seat")->json('data.id');
    resvSend($orderId);
    resvWrite('POST', "orders/{$orderId}/payments", ['tenders' => [['method' => 'cash', 'amount' => '700']]])->assertOk();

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
    foreach (PrintJob::query()->whereIn('document', ['advance_receipt', 'receipt'])->orderBy('document')->get() as $job) {
        app()->call([new PrintDocumentJob($job->id), 'handle'], ['transport' => $transport]);
    }

    expect($sent)->toHaveCount(2)
        ->and($sent[0])->toContain('ADVANCE RECEIPT')->toContain('ADV-000231')->toContain('RS-0012')->toContain('1,000.00')
        ->toContain('The advance is deducted from your final bill.')
        ->and($sent[1])->toContain('Advance paid ADV-000231')->toContain('-1,000.00')->toContain('BALANCE LKR')->toContain('687.40')
        ->and(app(AdvancePaper::class)->for(Advance::query()->sole())['rows'][6])->toBe(['Table', 'P1']);
});
