<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\BankDirectory;
use Hao159\VietQR\ValidationException;

/** @internal Human-readable details below (never within) the QR symbol. */
final class DetailsRenderer
{
    private static ?array $font = null;
    private static array $masks = [];

    private static function font(): array
    {
        if (self::$font === null) {
            $raw = file_get_contents(__DIR__ . '/../../data/fonts/details-glyphs.json');
            if ($raw === false) {
                throw new \RuntimeException('Bundled details glyph atlas is missing.');
            }
            self::$font = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        }
        return self::$font;
    }

    /** Validate display-only text and compose supported Vietnamese accents without intl. */
    private static function name($value): string
    {
        if (!is_string($value) || strlen($value) > 512 || !preg_match('//u', $value)) {
            throw new ValidationException('accountName', 'Expected a valid Vietnamese or ASCII account name.');
        }
        $value = trim(strtr($value, self::font()['compose']), ' ');
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (!$chars || count($chars) > 100) {
            throw new ValidationException('accountName', 'Account name must contain 1–100 characters.');
        }
        foreach ($chars as $char) {
            if (!isset(self::font()['glyphs'][$char])) {
                throw new ValidationException('accountName', 'Unsupported account name character; choose Vietnamese or printable ASCII.');
            }
        }
        return $value;
    }

    public static function fields(array $parsed, $accountName, array $options): array
    {
        $show = ['bankName' => true, 'accountName' => true, 'accountNo' => true, 'amount' => true, 'addInfo' => true];
        $bankLogo = null;
        foreach ($options as $key => $enabled) {
            if ($key === 'bankLogo') {
                $bankLogo = $enabled === null ? null : LogoImage::fromPng($enabled);
                continue;
            }
            if (!array_key_exists($key, $show) || !is_bool($enabled)) {
                throw new ValidationException('details', 'Use boolean bankName, accountName, accountNo, amount and addInfo options.');
            }
            $show[$key] = $enabled;
        }
        $accountName = $accountName === null ? null : self::name($accountName);
        $rows = [];
        if ($show['amount'] && $parsed['amount'] !== null) {
            // Format a decimal string without converting to float or machine-sized integer.
            $amount = preg_replace('/\B(?=(?:[0-9]{3})+\z)/', '.', $parsed['amount']);
            $rows[] = ['SỐ TIỀN (VND)', $amount . ' VNĐ', true];
        }
        if ($show['addInfo'] && $parsed['addInfo'] !== '') {
            $rows[] = ['Nội dung', $parsed['addInfo'], false];
        }
        if ($show['accountName'] && $accountName !== null) {
            $rows[] = ['Chủ tài khoản', $accountName, false];
        }
        if ($show['accountNo']) {
            $rows[] = [$parsed['accountNo'] === null ? 'Số thẻ' : 'Số tài khoản', $parsed['recipient'], false];
        }
        if ($bankLogo !== null) {
            $rows[] = ['', $bankLogo, false];
        }
        if ($show['bankName']) {
            $directory = BankDirectory::standard();
            $bank = $directory->find($parsed['bankBin']);
            $label = $directory->fullName($parsed['bankBin']) ?? ('BIN ' . $parsed['bankBin']);
            // A local directory entry outside the supported glyph range is
            // represented by the exact BIN rather than lossy or invented text.
            try {
                $label = self::name($label);
            } catch (ValidationException $e) {
                try {
                    $label = self::name($bank['name'] ?? ('BIN ' . $parsed['bankBin']));
                } catch (ValidationException $e) {
                    $label = 'BIN ' . $parsed['bankBin'];
                }
            }
            $rows[] = ['Ngân hàng', $label, false];
        }
        return $rows;
    }

    public static function width(int $symbolSide): int
    {
        return max(320, $symbolSide);
    }

    private static function chars(string $text): array
    {
        return preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function advance(string $char, int $size): int
    {
        return max(1, (int) round(self::font()['glyphs'][$char][0] * $size / self::font()['em']));
    }

    private static function measure(string $text, int $size): int
    {
        $w = 0;
        foreach (self::chars($text) as $char) {
            $w += self::advance($char, $size);
        }
        return $w;
    }

    /** Wrap without silently truncating bank, account, amount or memo. */
    private static function wrap(string $text, int $size, int $max): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if (self::measure($candidate, $size) <= $max) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
            }
            foreach (self::chars($word) as $char) {
                if ($line !== '' && self::measure($line . $char, $size) > $max) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $char;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }

    /** Render a line from the bundled antialiased glyph masks, always on white. */
    private static function line(string $text, int $width, int $size, array $color): array
    {
        $font = self::font();
        $height = (int) ceil($font['height'] * $size / $font['em']);
        $rows = array_fill(0, $height, str_repeat("\xff", $width * 3));
        $x = intdiv($width - self::measure($text, $size), 2);
        foreach (self::chars($text) as $char) {
            [$advance, $encoded] = $font['glyphs'][$char];
            $glyphWidth = $advance + 2 * $font['padding'];
            if (!isset(self::$masks[$char])) {
                $compressed = base64_decode($encoded, true);
                $mask = $compressed === false ? false : gzuncompress($compressed, $glyphWidth * $font['height']);
                if ($mask === false || strlen($mask) !== $glyphWidth * $font['height']) {
                    throw new \RuntimeException('Invalid bundled details glyph.');
                }
                self::$masks[$char] = $mask;
            }
            $mask = self::$masks[$char];
            $gw = (int) ceil($glyphWidth * $size / $font['em']);
            $start = $x - (int) round($font['padding'] * $size / $font['em']);
            for ($y = 0; $y < $height; ++$y) {
                $syf = ($y + 0.5) * $font['em'] / $size - 0.5;
                $sy = max(0, min($font['height'] - 1, (int) floor($syf)));
                $sy1 = min($font['height'] - 1, $sy + 1);
                $fy = max(0.0, $syf - $sy);
                for ($dx = 0; $dx < $gw; ++$dx) {
                    $px = $start + $dx;
                    if ($px < 0 || $px >= $width) {
                        continue;
                    }
                    $sxf = ($dx + 0.5) * $font['em'] / $size - 0.5;
                    $sx = max(0, min($glyphWidth - 1, (int) floor($sxf)));
                    $sx1 = min($glyphWidth - 1, $sx + 1);
                    $fx = max(0.0, $sxf - $sx);
                    $a0 = ord($mask[$sy * $glyphWidth + $sx]) * (1 - $fx) + ord($mask[$sy * $glyphWidth + $sx1]) * $fx;
                    $a1 = ord($mask[$sy1 * $glyphWidth + $sx]) * (1 - $fx) + ord($mask[$sy1 * $glyphWidth + $sx1]) * $fx;
                    $alpha = (int) round($a0 * (1 - $fy) + $a1 * $fy);
                    if ($alpha === 0) {
                        continue;
                    }
                    for ($c = 0; $c < 3; ++$c) {
                        $i = $px * 3 + $c;
                        $old = ord($rows[$y][$i]);
                        $rows[$y][$i] = chr(min($old, 255 - intdiv((255 - $color[$c]) * $alpha, 255)));
                    }
                }
            }
            $x += self::advance($char, $size);
        }
        return $rows;
    }

    /** RGB rows appended after the untouched, already-rendered QR image. */
    public static function render(array $fields, int $width): array
    {
        $rows = [];
        if (!$fields) {
            return $rows;
        }
        $factor = max(1, min(2, $width / 400));
        $small = (int) round(14 * $factor);
        $normal = (int) round(20 * $factor);
        $large = (int) round(30 * $factor);
        $gap = (int) round(9 * $factor);
        $white = str_repeat("\xff", 3 * $width);
        $rows = array_fill(0, $gap, $white);
        foreach ($fields as [$label, $value, $primary]) {
            if ($value instanceof LogoImage) {
                [$logoWidth, $logoHeight, $logoRows] = $value->fit((int) round(96 * $factor));
                $left = intdiv($width - $logoWidth, 2);
                $right = $width - $logoWidth - $left;
                foreach ($logoRows as $row) {
                    $rows[] = str_repeat("\xff", $left * 3) . $row . str_repeat("\xff", $right * 3);
                }
                $rows = array_merge($rows, array_fill(0, $gap, $white));
                continue;
            }
            // The amount is never wrapped if a readable reduced size fits.
            $size = $primary ? $large : $normal;
            if ($primary) {
                while ($size > $small && self::measure($value, $size) > $width - 32) {
                    --$size;
                }
            }
            foreach (self::wrap($label, $small, $width - 32) as $part) {
                $rows = array_merge($rows, self::line($part, $width, $small, [80, 96, 110]));
            }
            foreach (self::wrap($value, $size, $width - 32) as $part) {
                $rows = array_merge($rows, self::line($part, $width, $size, [15, 30, 44]));
            }
            $rows = array_merge($rows, array_fill(0, $gap, $white));
        }
        return array_merge($rows, array_fill(0, $gap, $white));
    }
}
