<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\ValidationException;

/** @internal NAPAS IBFT uses ASCII values; lengths equal the number of bytes. */
final class Tlv
{
    public static function encode(string $tag, string $value): string
    {
        $length = strlen($value);
        if (!preg_match('/\A[0-9]{2}\z/D', $tag) || $length < 1 || $length > 99) {
            throw new ValidationException('payload', 'Invalid tag or TLV length (1–99 bytes).');
        }

        return $tag . str_pad((string) $length, 2, '0', STR_PAD_LEFT) . $value;
    }

    /** @return array<string|int,string> PHP converts some numeric keys to ints. */
    public static function decode(string $text): array
    {
        $fields = [];
        $length = strlen($text);
        if ($length === 0) {
            throw new ValidationException('payload', 'Empty TLV data.');
        }
        for ($offset = 0; $offset < $length;) {
            if ($length - $offset < 4) {
                throw new ValidationException('payload', 'Truncated TLV header.');
            }
            $header = substr($text, $offset, 4);
            if (!preg_match('/\A[0-9]{4}\z/D', $header)) {
                throw new ValidationException('payload', 'Non-numeric TLV header.');
            }
            $tag = substr($header, 0, 2);
            $size = (int) substr($header, 2, 2);
            if ($size === 0 || $size > $length - $offset - 4) {
                throw new ValidationException('payload', 'Invalid or truncated TLV value.');
            }
            if (array_key_exists($tag, $fields)) {
                throw new ValidationException('payload', 'Duplicate TLV tag.');
            }
            $fields[$tag] = substr($text, $offset + 4, $size);
            $offset += 4 + $size;
        }

        return $fields;
    }

    /** CRC-16/CCITT-FALSE: polynomial 0x1021, initial 0xffff, no reflection or final XOR. */
    public static function crc(string $text): string
    {
        $crc = 0xffff;
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $crc ^= ord($text[$i]) << 8;
            for ($bit = 0; $bit < 8; ++$bit) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) !== 0 ? 0x1021 : 0)) & 0xffff;
            }
        }

        return sprintf('%04X', $crc);
    }

    public static function appendChecksum(string $text): string
    {
        $prefix = $text . '6304';

        return $prefix . self::crc($prefix);
    }

    /** Check final checksum only; this is not authentication or full structural validation. */
    public static function verifyChecksum(string $text): bool
    {
        if (strlen($text) < 8 || !preg_match('/6304([0-9A-F]{4})\z/D', $text, $match)) {
            return false;
        }

        return hash_equals(self::crc(substr($text, 0, -4)), $match[1]);
    }
}
