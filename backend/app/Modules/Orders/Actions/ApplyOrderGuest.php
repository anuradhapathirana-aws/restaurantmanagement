<?php

namespace App\Modules\Orders\Actions;

use App\Core\Enums\OrderType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Rules\OrderGuestRules;
use App\Modules\Orders\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Puts the validated guest fields on an order (spec §3, §3.1; database-plan §4). Called inside
 * the Send / Hold transaction (F5, F13); the caller saves the order.
 *
 * - PickMe, Uber Eats and Room service keep no personal details: always anonymous.
 * - No name, phone or address: anonymous. Details typed: this order only.
 * - Save to guest list: the guest is found by phone (or added) and linked.
 * - Anonymising a guest (a later feature) must blank phone_normalized, so they are never matched again.
 */
final class ApplyOrderGuest
{
    public function __construct(private readonly SettingsRepository $settings) {}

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
            $order->customer_id = $this->saveGuest($name, (string) $phone, $normalized, $address, $by, $order)->getKey();

            return;
        }

        $order->guest_privacy = GuestPrivacy::NotSaved;
    }

    /**
     * Found by phone, or added. A saved guest's stored name and address are only filled in when
     * empty, never overwritten, so a mistyped phone can't rename someone else (QA review). Each
     * add, restore and fill-in is in the activity log ("customers"), without the values.
     *
     * Safe inside Send's transaction: the find is a locking read (it sees rows committed after
     * the transaction began), and a lost insert race re-reads the winner's row the same way.
     */
    private function saveGuest(string $name, string $phone, string $normalized, ?string $address, User $by, Order $order): Customer
    {
        $customer = $this->findByPhone($normalized);

        if ($customer === null) {
            try {
                $customer = DB::transaction(fn (): Customer => Customer::query()->create([
                    'phone_normalized' => $normalized, 'name' => $name, 'phone' => $phone, 'address' => $address, 'created_by' => $by->getKey(),
                ]));
                $this->log($customer, $by, $order, 'added');

                return $customer;
            } catch (UniqueConstraintViolationException) {
                $customer = $this->findByPhone($normalized) ?? throw new RuntimeException('The saved guest vanished during Send.');
            }
        }

        if ($customer->trashed()) {
            $customer->restore();
            $this->log($customer, $by, $order, 'restored');
        }

        $missing = array_filter(
            ['name' => $customer->name === '' ? $name : null, 'address' => $customer->address === null ? $address : null],
            fn (?string $value): bool => $value !== null,
        );

        if ($missing !== []) {
            $customer->fill($missing)->save();
            $this->log($customer, $by, $order, 'filled-in', array_keys($missing));
        }

        return $customer;
    }

    private function findByPhone(string $normalized): ?Customer
    {
        return Customer::withTrashed()->where('phone_normalized', $normalized)->lockForUpdate()->first();
    }

    /** @param list<string> $fields the names of the fields filled in, never their values */
    private function log(Customer $customer, User $by, Order $order, string $event, array $fields = []): void
    {
        activity('customers')->performedOn($customer)->causedBy($by)->event($event)
            ->withProperties(['order' => $order->number, 'terminal_id' => $order->terminal_id, 'fields' => $fields])
            ->log($event);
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
