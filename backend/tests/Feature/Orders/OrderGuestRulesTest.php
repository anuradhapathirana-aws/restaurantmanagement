<?php

use App\Core\Enums\OrderType;
use App\Modules\Orders\Rules\OrderGuestRules;
use Illuminate\Support\Facades\Validator;

/*
 * Spec §3.1: the details each type needs at Send, with the messages word for word. The Send
 * request (F5) uses these rules; its endpoint test keeps one case of each.
 */

/** @param array<string, mixed> $input @return array<string, list<string>> */
function guestErrors(OrderType $type, array $input, string $prefix = ''): array
{
    return Validator::make($input, OrderGuestRules::rules($type, 94, $prefix), OrderGuestRules::messages($type, $prefix))->errors()->toArray();
}

it('needs a reachable phone and an address for Delivery', function (array $input): void {
    expect(collect(guestErrors(OrderType::Delivery, $input))->flatten()->unique()->all())
        ->toBe(['Enter a phone number and address for the rider.']);
})->with([
    'nothing' => [[]],
    'no address' => [['customer_phone' => '0771234567']],
    'no phone' => [['delivery_address' => 'No. 12, Galle Road']],
    'phone too short' => [['customer_phone' => '0771', 'delivery_address' => 'No. 12, Galle Road']],
]);

it('accepts a Delivery with a phone and an address, and no name', function (): void {
    expect(guestErrors(OrderType::Delivery, ['customer_phone' => '077 123 4567', 'delivery_address' => 'No. 12, Galle Road']))->toBe([]);
});

it('needs the platform order no. for PickMe and Uber Eats', function (OrderType $type, string $message): void {
    expect(guestErrors($type, ['rider_note' => 'Rider pickup']))->toBe(['external_ref' => [$message]]);
})->with([
    'PickMe' => [OrderType::PickMe, 'Enter the PickMe order no.'],
    'Uber Eats' => [OrderType::UberEats, 'Enter the Uber Eats order no.'],
]);

it('needs nothing for Takeaway, Pickup, Dine-in and Room service', function (OrderType $type): void {
    expect(guestErrors($type, []))->toBe([]);
})->with([OrderType::Takeaway, OrderType::Pickup, OrderType::DineIn, OrderType::RoomService]);

it('reads a pickup time only as hours and minutes', function (string $time, bool $ok): void {
    $errors = guestErrors(OrderType::Pickup, ['pickup_at' => $time]);

    expect($errors)->toBe($ok ? [] : ['pickup_at' => ['Enter the pickup time as hours and minutes, e.g. 20:15.']]);
})->with([
    ['20:15', true], ['7:05', true], ['00:00', true], ['23:59', true],
    ['24:00', false], ['20:60', false], ['2015', false], ['8pm', false],
]);

it('saves a guest only with a name and a phone', function (array $input, bool $ok): void {
    $errors = guestErrors(OrderType::Takeaway, ['save_guest' => true, ...$input]);

    expect($errors)->toBe($ok ? [] : ['save_guest' => ['Enter a name and phone first.']]);
})->with([
    'name and phone' => [['customer_name' => 'Kasun', 'customer_phone' => '0771234567'], true],
    'no name' => [['customer_phone' => '0771234567'], false],
    'blank name' => [['customer_name' => '  ', 'customer_phone' => '0771234567'], false],
    'short phone' => [['customer_name' => 'Kasun', 'customer_phone' => '0771'], false],
]);

it('finds the name and phone under a prefix when the fields are nested', function (): void {
    $input = ['guest' => ['save_guest' => true, 'customer_name' => 'Kasun', 'customer_phone' => '0771234567']];

    expect(guestErrors(OrderType::Takeaway, $input, 'guest.'))->toBe([])
        ->and(guestErrors(OrderType::Takeaway, ['guest' => ['save_guest' => true]], 'guest.'))
        ->toBe(['guest.save_guest' => ['Enter a name and phone first.']]);
});

it('keeps only the fields that belong to the type', function (): void {
    $input = ['customer_name' => 'Kasun', 'customer_phone' => '077', 'external_ref' => 'PM-1', 'delivery_address' => 'Road', 'guests' => 2];

    expect(OrderGuestRules::only(OrderType::PickMe, $input))->toBe(['external_ref' => 'PM-1'])
        ->and(OrderGuestRules::only(OrderType::Takeaway, $input))->toBe(['customer_name' => 'Kasun', 'customer_phone' => '077'])
        ->and(OrderGuestRules::only(OrderType::RoomService, $input))->toBe(['guests' => 2]);
});
