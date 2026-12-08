<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Core\Settings\SettingsRepository;
use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Http\Requests\CustomerLookupRequest;
use App\Modules\Orders\Http\Resources\SavedGuestResource;
use App\Modules\Orders\Models\Customer;
use App\Modules\Orders\Support\PhoneNumber;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/customers/lookup {phone}: the saved guest with exactly this phone number (spec §3.1,
 * "Saved guest: {name}."), or `data: null`. One exact match or nothing: it never lists or
 * searches, so it can't be used to browse the guest list. Throttled per terminal. No match is
 * an ordinary answer (200), not a 404, so the browser logs no error while the cashier types.
 */
final class CustomerLookupController
{
    /** Lookups one person may make in an hour, on any terminal (a busy shift needs far fewer). */
    public const PER_PERSON_PER_HOUR = 200;

    public function __invoke(CustomerLookupRequest $request, SettingsRepository $settings): JsonResponse
    {
        $limitKey = 'customer-lookup:staff:'.CurrentStaff::user($request)->getKey();

        if (RateLimiter::tooManyAttempts($limitKey, self::PER_PERSON_PER_HOUR)) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => RateLimiter::availableIn($limitKey)]);
        }

        RateLimiter::hit($limitKey, 3600);
        $countryCode = $settings->for(CurrentTerminal::of($request))->int('privacy.phone_country_code');
        $phone = PhoneNumber::normalize($request->string('phone')->toString(), $countryCode);

        $customer = $phone === null ? null : Customer::query()
            ->where('phone_normalized', $phone)
            ->whereNull('anonymised_at')
            ->first(['id', 'name', 'address']);

        $response = $customer === null
            ? response()->json(['data' => null])
            : SavedGuestResource::make($customer)->response($request);

        return $response->header('Cache-Control', 'no-store');
    }
}
