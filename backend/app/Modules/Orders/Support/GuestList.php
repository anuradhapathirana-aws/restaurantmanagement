<?php

namespace App\Modules\Orders\Support;

use App\Models\User;
use App\Modules\Orders\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Save to guest list (database-plan §4, spec §3.1 and §8): the guest is found by phone, or added.
 * Used by Send (ApplyOrderGuest) and by a table reservation (F8).
 *
 * - A saved guest's stored name and address are only filled in when empty, never overwritten, so a
 *   mistyped phone can't rename someone else (QA review).
 * - Each add, restore and fill-in is in the activity log ("customers"), without the values.
 * - Safe inside the caller's transaction: the find is a locking read (it sees rows committed after
 *   the transaction began), and a lost insert race re-reads the winner's row the same way.
 * - Anonymising a guest (a later feature) must blank phone_normalized, so they are never matched again.
 */
final class GuestList
{
    /** @param  array<string, string|null>  $context  what to log it against, e.g. ['order' => 'A-0119'] or ['reservation' => 'RS-0012'] */
    public function save(string $name, string $phone, string $normalized, ?string $address, User $by, array $context): Customer
    {
        $customer = $this->findByPhone($normalized);

        if ($customer === null) {
            try {
                $customer = DB::transaction(fn (): Customer => Customer::query()->create([
                    'phone_normalized' => $normalized, 'name' => $name, 'phone' => $phone, 'address' => $address, 'created_by' => $by->getKey(),
                ]));
                $this->log($customer, $by, $context, 'added');

                return $customer;
            } catch (UniqueConstraintViolationException) {
                $customer = $this->findByPhone($normalized) ?? throw new RuntimeException('The saved guest vanished while saving.');
            }
        }

        if ($customer->trashed()) {
            $customer->restore();
            $this->log($customer, $by, $context, 'restored');
        }

        $missing = array_filter(
            ['name' => $customer->name === '' ? $name : null, 'address' => $customer->address === null ? $address : null],
            fn (?string $value): bool => $value !== null,
        );

        if ($missing !== []) {
            $customer->fill($missing)->save();
            $this->log($customer, $by, $context, 'filled-in', array_keys($missing));
        }

        return $customer;
    }

    private function findByPhone(string $normalized): ?Customer
    {
        return Customer::withTrashed()->where('phone_normalized', $normalized)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, string|null>  $context
     * @param  list<string>  $fields  the names of the fields filled in, never their values
     */
    private function log(Model $customer, User $by, array $context, string $event, array $fields = []): void
    {
        activity('customers')->performedOn($customer)->causedBy($by)->event($event)
            ->withProperties([...$context, 'fields' => $fields])
            ->log($event);
    }
}
