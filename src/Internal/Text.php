<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\ValidationException;

/** @internal */
final class Text
{
    /** Deterministic Vietnamese transliteration (including decomposed accents), no locale dependence. */
    public static function ascii($value, string $field, int $max, bool $strict = false, int $min = 1): string
    {
        // Bound work before regexes and never truncate an order reference.
        if (!is_string($value) || strlen($value) > 1024 || !preg_match('//u', $value)) {
            throw new ValidationException($field, 'Expected valid UTF-8 text.');
        }
        $groups = [
            'a' => 'àáảãạăằắẳẵặâầấẩẫậ',
            'A' => 'ÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬ',
            'e' => 'èéẻẽẹêềếểễệ',
            'E' => 'ÈÉẺẼẸÊỀẾỂỄỆ',
            'i' => 'ìíỉĩị',
            'I' => 'ÌÍỈĨỊ',
            'o' => 'òóỏõọôồốổỗộơờớởỡợ',
            'O' => 'ÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢ',
            'u' => 'ùúủũụưừứửữự',
            'U' => 'ÙÚỦŨỤƯỪỨỬỮỰ',
            'y' => 'ỳýỷỹỵ',
            'Y' => 'ỲÝỶỸỴ',
            'd' => 'đ',
            'D' => 'Đ',
        ];
        $map = [];
        foreach ($groups as $base => $chars) {
            foreach (preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY) as $char) {
                $map[$char] = $base;
            }
        }
        $ascii = strtr($value, $map);
        // Only the marks used by Vietnamese and attached to a Vietnamese vowel.
        $ascii = preg_replace('/([aAeEiIoOuUyY])(?:[\x{0300}\x{0301}\x{0303}\x{0309}\x{0323}\x{0302}\x{0306}\x{031B}])+/u', '$1', $ascii);
        if (!is_string($ascii)) {
            throw new ValidationException($field, 'Malformed text.');
        }
        // Liberal core text permits printable ASCII (including punctuation); legacy
        // migration is alphanumeric plus space, as documented by the retired API.
        $pattern = $strict ? '/\A[A-Za-z0-9 ]*\z/D' : '/\A[\x20-\x7E]*\z/D';
        if (!preg_match($pattern, $ascii) || strlen($ascii) < $min || strlen($ascii) > $max
            || ($min > 0 && trim($ascii, ' ') === '')) {
            throw new ValidationException($field, 'Invalid characters or length (' . $min . '–' . $max . ' ASCII bytes after Vietnamese normalization).');
        }

        return $ascii;
    }

    /** Validate already-decoded bytes without altering scanned data. */
    public static function received(string $value, int $max): void
    {
        if (strlen($value) > $max || !preg_match('/\A[\x20-\x7E]+\z/D', $value)
            || trim($value, ' ') === '') {
            throw new ValidationException('payload', 'Invalid text field.');
        }
    }
}
