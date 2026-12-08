<?php

use App\Core\Enums\OrderType;
use App\Core\Enums\SettingScope;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Orders\Actions\ApplyOrderGuest;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Customer;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->terminal = Terminal::factory()->create();
    $this->user = User::factory()->create();
});

/** @param array<string, mixed> $input */
function applyGuest(OrderType $type, array $input): Order
{
    $order = Order::query()->create([
        'outlet_id' => test()->terminal->outlet_id, 'number' => 'A-'.random_int(1000, 9999), 'order_type' => $type,
        'status' => OrderStatus::Open, 'terminal_id' => test()->terminal->id, 'opened_by' => test()->user->id,
    ]);
    app(ApplyOrderGuest::class)->handle($order, $input, test()->user);
    $order->save();

    return $order->refresh();
}

it('keeps no details when none were typed', function (): void {
    $order = applyGuest(OrderType::Takeaway, ['customer_name' => '  ', 'customer_phone' => '']);

    expect($order->guest_privacy)->toBe(GuestPrivacy::Anonymous)
        ->and($order->customer_name)->toBeNull()
        ->and(Customer::query()->count())->toBe(0);
});

it('keeps typed details on this order only when the guest did not agree to be saved', function (): void {
    $order = applyGuest(OrderType::Delivery, ['customer_name' => 'Dilani', 'customer_phone' => '071 222 3344', 'delivery_address' => 'No. 12, Galle Road']);

    expect($order->only(['customer_name', 'customer_phone', 'delivery_address', 'customer_id']))
        ->toBe(['customer_name' => 'Dilani', 'customer_phone' => '071 222 3344', 'delivery_address' => 'No. 12, Galle Road', 'customer_id' => null])
        ->and($order->guest_privacy)->toBe(GuestPrivacy::NotSaved)
        ->and(Customer::query()->count())->toBe(0);
});

it('adds the guest to the guest list when they agree', function (): void {
    $order = applyGuest(OrderType::Takeaway, ['customer_name' => 'Kasun', 'customer_phone' => '077 123 4567', 'save_guest' => true]);

    $customer = Customer::query()->sole();
    expect($order->guest_privacy)->toBe(GuestPrivacy::Saved)
        ->and($order->customer_id)->toBe($customer->id)
        ->and($customer->only(['name', 'phone', 'phone_normalized', 'created_by']))
        ->toBe(['name' => 'Kasun', 'phone' => '077 123 4567', 'phone_normalized' => '+94771234567', 'created_by' => test()->user->id]);
});

it('finds a saved guest by phone however it is typed, never adds them twice and never overwrites them', function (): void {
    $saved = Customer::query()->create(['name' => 'Kasun', 'phone' => '0771234567', 'phone_normalized' => '+94771234567', 'address' => 'No. 45, Temple Road']);

    $order = applyGuest(OrderType::Delivery, ['customer_name' => 'Someone Else', 'customer_phone' => '+94 77 123 4567', 'delivery_address' => 'No. 9, Sea Street', 'save_guest' => '1']);

    expect(Customer::query()->count())->toBe(1)
        ->and($order->customer_id)->toBe($saved->id)
        ->and($order->only(['customer_name', 'delivery_address']))->toBe(['customer_name' => 'Someone Else', 'delivery_address' => 'No. 9, Sea Street'])
        ->and($saved->refresh()->only(['name', 'address']))->toBe(['name' => 'Kasun', 'address' => 'No. 45, Temple Road'])
        ->and(Activity::query()->where('log_name', 'customers')->count())->toBe(0);
});

it('fills in a saved guest\'s missing address, and logs which field without its value', function (): void {
    $saved = Customer::query()->create(['name' => 'Kasun', 'phone' => '0771234567', 'phone_normalized' => '+94771234567']);

    $order = applyGuest(OrderType::Delivery, ['customer_name' => 'Kasun', 'customer_phone' => '0771234567', 'delivery_address' => 'No. 45, Temple Road', 'save_guest' => true]);

    $log = Activity::query()->where('log_name', 'customers')->sole();
    expect($saved->refresh()->address)->toBe('No. 45, Temple Road')
        ->and($log->event)->toBe('filled-in')
        ->and($log->causer_id)->toBe(test()->user->id)
        ->and($log->properties->all())->toEqual(['order' => $order->number, 'terminal_id' => $order->terminal_id, 'fields' => ['address']]);
});

it('logs a guest added to the guest list', function (): void {
    applyGuest(OrderType::Takeaway, ['customer_name' => 'Kasun', 'customer_phone' => '0771234567', 'save_guest' => true]);

    expect(Activity::query()->where('log_name', 'customers')->sole())
        ->event->toBe('added')
        ->subject_id->toBe(Customer::query()->sole()->id);
});

it('finds the saved guest inside the Send transaction', function (): void {
    $order = DB::transaction(function (): Order {
        Order::query()->count(); // Send has already read in this transaction
        Customer::query()->create(['name' => 'Kasun', 'phone' => '0771234567', 'phone_normalized' => '+94771234567']);

        return applyGuest(OrderType::Takeaway, ['customer_name' => 'Kasun', 'customer_phone' => '0771234567', 'save_guest' => true]);
    });

    expect(Customer::query()->count())->toBe(1)
        ->and($order->customer_id)->toBe(Customer::query()->sole()->id);
});

it('brings back a removed guest instead of failing on the same phone', function (): void {
    $removed = Customer::query()->create(['name' => 'Kasun', 'phone' => '0771234567', 'phone_normalized' => '+94771234567']);
    $removed->delete();

    $order = applyGuest(OrderType::Takeaway, ['customer_name' => 'Kasun', 'customer_phone' => '0771234567', 'save_guest' => true]);

    expect($order->customer_id)->toBe($removed->id)
        ->and($removed->refresh()->trashed())->toBeFalse();
});

it('uses the country code setting to match numbers', function (): void {
    app(UpdateSetting::class)->handle('privacy.phone_country_code', 44, SettingScope::Global);

    applyGuest(OrderType::Takeaway, ['customer_name' => 'Sam', 'customer_phone' => '020 7946 0958', 'save_guest' => true]);

    expect(Customer::query()->sole()->phone_normalized)->toBe('+442079460958');
});

it('keeps no personal details on PickMe, Uber Eats and Room service orders', function (OrderType $type, array $input, array $kept): void {
    $order = applyGuest($type, $input);

    expect($order->guest_privacy)->toBe(GuestPrivacy::Anonymous)
        ->and($order->only(array_keys($kept)))->toBe($kept)
        ->and($order->customer_name)->toBeNull()
        ->and($order->customer_phone)->toBeNull();
})->with([
    'PickMe' => [OrderType::PickMe, ['external_ref' => 'PM-58213', 'rider_note' => 'Rider pickup', 'customer_name' => 'Kasun'], ['external_ref' => 'PM-58213', 'rider_note' => 'Rider pickup']],
    'Uber Eats' => [OrderType::UberEats, ['external_ref' => 'UE-7F3K', 'customer_phone' => '0771234567', 'save_guest' => true], ['external_ref' => 'UE-7F3K']],
    'Room service' => [OrderType::RoomService, ['guests' => 2, 'customer_name' => 'S. Fernando'], ['guests' => 2]],
]);

it('sets the pickup time today, or tomorrow when it has passed', function (string $time, string $expected): void {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(18, 30, 45));

    $order = applyGuest(OrderType::Pickup, ['pickup_at' => $time]);

    expect($order->pickup_at?->format('Y-m-d H:i'))->toBe($expected);
})->with([
    'later today' => ['20:15', '2026-12-08 20:15'],
    'already passed' => ['9:05', '2026-12-09 09:05'],
    'this minute' => ['18:30', '2026-12-08 18:30'],
]);

it('keeps the table name and guests of a Dine-in order without tables', function (): void {
    $order = applyGuest(OrderType::DineIn, ['customer_name' => '5', 'guests' => 3]);

    expect($order->only(['customer_name', 'guests']))->toBe(['customer_name' => '5', 'guests' => 3])
        ->and($order->guest_privacy)->toBe(GuestPrivacy::NotSaved);
});
