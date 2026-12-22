<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\ValidationException;

/** @internal */
final class Fields
{
    public const GUID = 'A000000727';
    public const ACCOUNT = 'QRIBFTTA';
    public const CARD = 'QRIBFTTC';

    public static function bin($value): string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || !preg_match('/\A[0-9]{6}\z/D', $value)) {
            throw new ValidationException('acqId', 'Expected a six-digit bank BIN.');
        }

        return $value;
    }

    public static function account($value): string
    {
        // NAPAS consumer ID can be alphanumeric (for example a virtual account).
        // A deliberately conservative subset is accepted; preserve every byte.
        if (!is_string($value) || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,18}\z/D', $value)) {
            throw new ValidationException('accountNo', 'Expected a 1–19 character account identifier as a string.');
        }

        return $value;
    }

    public static function card($value, string $bin): string
    {
        // Transfer-to-card needs the receiving card number, never CVV, PIN or expiry.
        if (!is_string($value) || !preg_match('/\A[0-9]{12,19}\z/D', $value) || substr($value, 0, 6) !== $bin) {
            throw new ValidationException('cardNumber', 'Expected a 12–19 digit card number starting with the bank BIN.');
        }

        return $value;
    }

    /** VND whole units, string output (safe on 32-bit PHP and in JSON). */
    public static function amount($amount): ?string
    {
        if ($amount === null) {
            return null;
        }
        if (is_int($amount)) {
            $amount = (string) $amount;
        }
        if (!is_string($amount) || !preg_match('/\A[0-9]{1,13}\z/D', $amount)) {
            throw new ValidationException('amount', 'Expected whole VND as a positive integer or decimal digits (up to 13).');
        }
        $amount = ltrim($amount, '0');

        // A zero amount means that tag 54 is omitted, not encoded as zero.
        return $amount === '' ? null : $amount;
    }

    /** Accept trailing decimal point (per spec) only from an already generated QR. */
    public static function receivedAmount(string $amount): string
    {
        if (strlen($amount) > 13 || !preg_match('/\A[0-9]+\.?\z/D', $amount)) {
            throw new ValidationException('payload', 'Invalid VND amount.');
        }
        $fixed = self::amount(rtrim($amount, '.'));
        if ($fixed === null) {
            throw new ValidationException('payload', 'Encoded amount must be positive.');
        }

        return $fixed;
    }
}
