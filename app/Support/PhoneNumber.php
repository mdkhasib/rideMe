<?php

namespace App\Support;

/**
 * Bangladeshi mobile numbers, stored as +8801XXXXXXXXX.
 */
class PhoneNumber
{
    /** Returns the number in +8801XXXXXXXXX form, or null if it is not a valid BD mobile number. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '1') && strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        if (! preg_match('/^01[3-9]\d{8}$/', $digits)) {
            return null;
        }

        return '+88'.$digits;
    }
}
