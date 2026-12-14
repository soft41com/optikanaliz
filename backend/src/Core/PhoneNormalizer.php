<?php

declare(strict_types=1);

namespace App\Core;

final class PhoneNormalizer
{
    /**
     * Normalizes Turkish phone numbers into +905XXXXXXXXX format.
     * Returns null if empty; returns null if invalid when $strict = true.
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', trim($raw));
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '0090')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            return '+90' . $digits;
        }

        return null;
    }

    public static function mask(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }
        $len = strlen($phone);
        if ($len < 6) {
            return str_repeat('*', $len);
        }
        return substr($phone, 0, 5) . str_repeat('*', max(2, $len - 7)) . substr($phone, -2);
    }
}
