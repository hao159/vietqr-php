<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Encoder\ByteMatrix;
use BaconQrCode\Common\ErrorCorrectionLevel;
use Hao159\VietQR\ValidationException;

/** @internal Use BaconQrCode for the QR symbol; emit lossless square-module images. */
final class Renderer
{
    public const QUIET_ZONE = 4;

    public static function matrix(string $payload): ByteMatrix
    {
        // NAPAS profile above is ASCII, so ISO-8859-1 retains every byte.
        return Encoder::encode($payload, ErrorCorrectionLevel::M(), 'ISO-8859-1')->getMatrix();
    }

    public static function scale($scale): int
    {
        // Fixed, bounded integer pixels per module; don't blur/crop the quiet zone.
        if (!is_int($scale) || $scale < 2 || $scale > 16) {
            throw new ValidationException('scale', 'Choose an integer from 2 to 16 pixels per module.');
        }

        return $scale;
    }

    public static function media($media): string
    {
        if (!is_string($media) || !in_array(strtolower($media), ['png', 'svg'], true)) {
            throw new ValidationException('media', 'Supported image formats: png and svg.');
        }

        return strtolower($media);
    }

    public static function svg(ByteMatrix $matrix, int $scale): string
    {
        $modules = $matrix->getWidth();
        $side = $modules + self::QUIET_ZONE * 2;
        $path = '';
        for ($y = 0; $y < $modules; ++$y) {
            for ($x = 0; $x < $modules;) {
                if ($matrix->get($x, $y) !== 1) {
                    ++$x;
                    continue;
                }
                $start = $x;
                while ($x < $modules && $matrix->get($x, $y) === 1) {
                    ++$x;
                }
                // A closed rectangle for each horizontal dark run, no raw text
                // or user-controlled attribute is interpolated.
                $path .= 'M' . ($start + self::QUIET_ZONE) . ' ' . ($y + self::QUIET_ZONE)
                    . 'h' . ($x - $start) . 'v1h-' . ($x - $start) . 'z';
            }
        }
        $pixels = $side * $scale;

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pixels . '" height="' . $pixels
            . '" viewBox="0 0 ' . $side . ' ' . $side . '" shape-rendering="crispEdges">'
            . '<rect width="' . $side . '" height="' . $side . '" fill="#fff"/>'
            . '<path d="' . $path . '" fill="#000"/></svg>';
    }

    public static function png(ByteMatrix $matrix, int $scale): string
    {
        $modules = $matrix->getWidth();
        $side = ($modules + self::QUIET_ZONE * 2) * $scale;
        // Grayscale 8-bit PNG. Each scanline starts with filter 0; integer
        // module scaling preserves edges. ext-zlib is the only image dependency.
        $blank = "\x00" . str_repeat("\xff", $side);
        $data = str_repeat($blank, self::QUIET_ZONE * $scale);
        $pad = str_repeat("\xff", self::QUIET_ZONE * $scale);
        for ($y = 0; $y < $modules; ++$y) {
            $row = "\x00" . $pad;
            for ($x = 0; $x < $modules; ++$x) {
                $row .= str_repeat($matrix->get($x, $y) === 1 ? "\x00" : "\xff", $scale);
            }
            $data .= str_repeat($row . $pad, $scale);
        }
        $data .= str_repeat($blank, self::QUIET_ZONE * $scale);
        $compressed = gzcompress($data, 6);
        if ($compressed === false) {
            throw new \RuntimeException('Could not compress the PNG image.');
        }

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $side, $side, 8, 0, 0, 0, 0))
            . self::chunk('IDAT', $compressed)
            . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        // hash('crc32b', ..., true) yields exactly four network-order bytes on
        // both 32-bit and 64-bit builds.
        return pack('N', strlen($data)) . $type . $data . hash('crc32b', $type . $data, true);
    }
}
