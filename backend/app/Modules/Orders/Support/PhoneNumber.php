<?php

namespace App\Modules\Orders\Support;

/**
 * Phone numbers in one international form (+94771234567), so a guest is found however the
 * number was typed (spec §3.1). The country code comes from privacy.phone_country_code.
 */
final class PhoneNumber
{
    /** The fewest digits after this country's code (the POS uses the same limit). */
    public const MIN_DIGITS = 9;

    /** The fewest digits of a foreign number typed with + or 00, country code included. */
    public const MIN_FOREIGN_DIGITS = 8;

    /** E.164 allows at most 15 digits. */
    private const MAX_DIGITS = 15;

    /** "077 123 4567" → "+94771234567"; null when it can't be a phone number. */
    public static function normalize(?string $raw, int $countryCode): ?string
    {
        $raw = trim((string) $raw);
        $digits = (string) preg_replace('/\D/', '', $raw);
        $code = (string) $countryCode;

        if (str_starts_with($raw, '+')) {
            $international = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $international = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $international = $code.substr($digits, 1);
        } elseif (strlen($digits) > self::MIN_DIGITS && str_starts_with($digits, $code)) {
            $international = $digits;
        } else {
            $international = $code.$digits;
        }

        if (strlen($international) > self::MAX_DIGITS) {
            return null;
        }

        // This country's numbers need their full length; another country's are checked as a whole.
        $short = str_starts_with($international, $code)
            ? strlen($international) - strlen($code) < self::MIN_DIGITS
            : strlen($international) < self::MIN_FOREIGN_DIGITS;

        return $short ? null : '+'.$international;
    }
}
