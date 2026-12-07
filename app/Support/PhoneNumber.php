<?php

namespace App\Support;

use Closure;

class PhoneNumber
{
    /**
     * Normalize an Ethiopian local mobile number (09/07 + 8 digits) or international number.
     */
    public static function normalize(string $raw): string
    {
        $normalized = preg_replace('/[\s\-()]+/', '', trim($raw)) ?? '';

        if (preg_match('/^0[79]\d{8}$/', $normalized)) {
            $normalized = '+251'.substr($normalized, 1);
        }

        return $normalized;
    }

    /**
     * Return a Laravel validation closure for Ethiopian or international phone numbers.
     */
    public static function validationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $raw = trim((string) $value);
            if ($raw === '') {
                return;
            }

            if (! preg_match('/^[0-9+\-\s()]+$/', $raw)) {
                $fail('Phone number may only contain digits, spaces, +, -, and parentheses.');

                return;
            }

            $normalized = self::normalize($raw);

            if (! preg_match('/^\+[1-9]/', $normalized)) {
                $fail('Enter an Ethiopian number (e.g. 0911121314) or include a country code (e.g. +251 911 121 314).');

                return;
            }

            if (! preg_match('/^\+[1-9]\d{7,14}$/', $normalized)) {
                $fail('Enter a valid Ethiopian number (e.g. 0911121314) or international number (8-15 digits).');
            }
        };
    }
}
