<?php

namespace App\Modules\Orders\Actions;

use App\Core\Enums\OrderType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Rules\OrderGuestRules;
use App\Modules\Orders\Support\GuestList;
use App\Modules\Orders\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * Puts the validated guest fields on an order (spec §3, §3.1; database-plan §4). Called inside
 * the Send / Hold transaction (F5, F13); the caller saves the order.
 *
 * - PickMe, Uber Eats and Room service keep no personal details: always anonymous.
 * - No name, phone or address: anonymous. Details typed: this order only.
 * - Save to guest list: the guest is found by phone (or added) and linked (GuestList).
 */
final class ApplyOrderGuest
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly GuestList $guests,
    ) {}

    /** @param array<string, mixed> $input the validated fields (OrderGuestRules) */
    public function handle(Order $order, array $input, User $by): void
    {
        $type = $order->order_type;
        $input = OrderGuestRules::only($type, $input);
        $text = fn (string $key): ?string => self::clean($input[$key] ?? null);

        $name = $text('customer_name');
        $phone = $text('customer_phone');
        $address = $text('delivery_address');

        $order->fill([
            'customer_name' => $name,
            'customer_phone' => $phone,
            'delivery_address' => $address,
            'pickup_at' => self::pickupAt($text('pickup_at')),
            'external_ref' => $text('external_ref'),
            'rider_note' => $text('rider_note'),
            'room_booking_room_id' => $text('room_booking_room_id'),
            'customer_id' => null,
        ]);

        if (isset($input['guests'])) {
            $order->guests = (int) $input['guests'];
        }

        $personal = ! in_array($type, [OrderType::PickMe, OrderType::UberEats, OrderType::RoomService], true)
            && ($name !== null || $phone !== null || $address !== null);

        if (! $personal) {
            $order->guest_privacy = GuestPrivacy::Anonymous;

            return;
        }

        $countryCode = $this->settings->for($order->loadMissing('terminal')->terminal)->int('privacy.phone_country_code');
        $normalized = PhoneNumber::normalize($phone, $countryCode);

        if (filter_var($input['save_guest'] ?? false, FILTER_VALIDATE_BOOLEAN) && $name !== null && $normalized !== null) {
            $order->guest_privacy = GuestPrivacy::Saved;
            $order->customer_id = $this->guests->save($name, (string) $phone, $normalized, $address, $by, ['order' => $order->number, 'terminal_id' => $order->terminal_id])->getKey();

            return;
        }

        $order->guest_privacy = GuestPrivacy::NotSaved;
    }

    /** "20:15" → today at 20:15, or tomorrow when that time has already passed (decision D6). */
    private static function pickupAt(?string $time): ?CarbonImmutable
    {
        if ($time === null || preg_match(OrderGuestRules::PICKUP_TIME, $time) !== 1) {
            return null;
        }

        [$hour, $minute] = array_map('intval', explode(':', $time));
        $now = CarbonImmutable::now()->startOfMinute();
        $at = $now->setTime($hour, $minute);

        // The current minute is still today; only a time already gone is tomorrow.
        return $at->lessThan($now) ? $at->addDay() : $at;
    }

    private static function clean(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
