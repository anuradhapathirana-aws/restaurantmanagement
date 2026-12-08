<?php

namespace App\Modules\Orders\Rules;

use App\Core\Enums\OrderType;
use App\Modules\Orders\Support\PhoneNumber;
use Closure;

/**
 * The guest fields of an order, per type (spec §3, §3.1). Shared by the Send and Hold
 * requests (F5, F13). Fields that don't belong to the type are dropped, never stored.
 */
final class OrderGuestRules
{
    public const PICKUP_TIME = '/^([01]?\d|2[0-3]):[0-5]\d$/';

    /** @return list<string> */
    public static function fields(OrderType $type): array
    {
        return match ($type) {
            OrderType::DineIn, OrderType::Buffet => ['customer_name', 'guests'],
            OrderType::Takeaway => ['customer_name', 'customer_phone', 'save_guest'],
            OrderType::Pickup => ['customer_name', 'customer_phone', 'pickup_at', 'save_guest'],
            OrderType::Delivery => ['customer_name', 'customer_phone', 'delivery_address', 'save_guest'],
            OrderType::PickMe, OrderType::UberEats => ['external_ref', 'rider_note'],
            OrderType::RoomService => ['room_booking_room_id', 'guests'],
        };
    }

    /** Only the fields of this type, from the request input. @param array<string, mixed> $input @return array<string, mixed> */
    public static function only(OrderType $type, array $input): array
    {
        return array_intersect_key($input, array_flip(self::fields($type)));
    }

    /**
     * @param  string  $prefix  when the guest fields are nested in the request, e.g. "guest."
     * @return array<string, list<mixed>>
     */
    public static function rules(OrderType $type, int $countryCode, string $prefix = ''): array
    {
        $rules = [
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'pickup_at' => ['nullable', 'string', 'regex:'.self::PICKUP_TIME],
            'external_ref' => ['nullable', 'string', 'max:40'],
            'rider_note' => ['nullable', 'string', 'max:255'],
            'guests' => ['nullable', 'integer', 'min:0', 'max:99'],
            'save_guest' => ['sometimes', 'boolean', new SaveGuestNeedsNameAndPhone($countryCode, $prefix)],
            'room_booking_room_id' => ['nullable', 'ulid'],
        ];

        if ($type === OrderType::Delivery) {
            $rules['customer_phone'] = ['required', 'string', 'max:30', self::reachablePhone($countryCode)];
            $rules['delivery_address'] = ['required', 'string', 'max:500'];
        }

        if ($type === OrderType::PickMe || $type === OrderType::UberEats) {
            $rules['external_ref'] = ['required', 'string', 'max:40'];
        }

        $rules = array_intersect_key($rules, array_flip(self::fields($type)));

        return $prefix === '' ? $rules : array_combine(array_map(fn (string $key): string => $prefix.$key, array_keys($rules)), $rules);
    }

    /** The wording of spec §3.1, word for word. @return array<string, string> */
    public static function messages(OrderType $type, string $prefix = ''): array
    {
        $messages = [
            'customer_phone.required' => 'Enter a phone number and address for the rider.',
            'delivery_address.required' => 'Enter a phone number and address for the rider.',
            'external_ref.required' => $type === OrderType::UberEats ? 'Enter the Uber Eats order no.' : 'Enter the PickMe order no.',
            'pickup_at.regex' => 'Enter the pickup time as hours and minutes, e.g. 20:15.',
        ];

        return $prefix === '' ? $messages : array_combine(array_map(fn (string $key): string => $prefix.$key, array_keys($messages)), $messages);
    }

    private static function reachablePhone(int $countryCode): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($countryCode): void {
            if (PhoneNumber::normalize(is_string($value) ? $value : null, $countryCode) === null) {
                $fail('Enter a phone number and address for the rider.');
            }
        };
    }
}
