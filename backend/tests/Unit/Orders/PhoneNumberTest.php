<?php

use App\Modules\Orders\Support\PhoneNumber;

it('turns the ways a number is typed into one international form', function (string $typed, ?string $expected): void {
    expect(PhoneNumber::normalize($typed, 94))->toBe($expected);
})->with([
    'local with spaces' => ['077 123 4567', '+94771234567'],
    'local, no spaces' => ['0771234567', '+94771234567'],
    'international' => ['+94 77 123 4567', '+94771234567'],
    'with 00' => ['0094771234567', '+94771234567'],
    'country code, no plus' => ['94771234567', '+94771234567'],
    'nine digits, no leading 0' => ['771234567', '+94771234567'],
    'dashes and brackets' => ['(077) 123-4567', '+94771234567'],
    'another country' => ['+44 20 7946 0958', '+442079460958'],
    'short foreign number (Maldives)' => ['+960 777 1234', '+9607771234'],
    'short foreign number with 00' => ['00960 777 1234', '+9607771234'],
    'this country, too short after the code' => ['+94 1234567', null],
    'foreign, too short' => ['+44 1234', null],
    'too short' => ['077 123 45', null],
    'empty' => ['', null],
    'letters only' => ['call me', null],
    'too long' => ['+1234567890123456', null],
]);

it('uses the country code it is given', function (): void {
    expect(PhoneNumber::normalize('020 7946 0958', 44))->toBe('+442079460958');
});
