<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Common\Version;
use BaconQrCode\Encoder\ByteMatrix;
use BaconQrCode\Encoder\Encoder;
use Hao159\VietQR\ValidationException;

/** @internal Opt-in rendering, leaving the original renderer unchanged. */
final class StyledRenderer
{
    public const MIN_LOGO_PERCENT = 8;
    public const MAX_LOGO_PERCENT = 18;

    public static function percent($percent): int
    {
        if (!is_int($percent) || $percent < self::MIN_LOGO_PERCENT || $percent > self::MAX_LOGO_PERCENT) {
            throw new ValidationException('logoPercent', 'Choose an integer from 8 to 18 percent of the QR symbol.');
        }

        return $percent;
    }

    public static function border($color, $width): array
    {
        if (!is_string($color) || !preg_match('/\A#[0-9A-Fa-f]{6}\z/D', $color)) {
            throw new ValidationException('borderColor', 'Use a six-digit hexadecimal color, e.g. #145C58.');
        }
        if (!is_int($width) || $width < 1 || $width > 8) {
            throw new ValidationException('borderWidth', 'Choose an integer from 1 to 8 modules.');
        }

        return [strtoupper($color), $width];
    }

    /** High error correction plus an alignment-pattern-safe center. */
    public static function logoMatrix(string $payload, int $percent): ByteMatrix
    {
        $qr = Encoder::encode($payload, ErrorCorrectionLevel::H(), 'ISO-8859-1');
        $version = $qr->getVersion();
        if (self::centerIsSafe($version, $percent)) {
            return $qr->getMatrix();
        }

        // The smallest H symbol may place an alignment pattern exactly in
        // the center (especially versions 7–13). Never erase it. Use the
        // smallest larger standard version whose entire center box is clear.
        for ($number = $version->getVersionNumber() + 1; $number <= 40; ++$number) {
            $candidate = Version::getVersionForNumber($number);
            if (self::centerIsSafe($candidate, $percent)) {
                return Encoder::encode($payload, ErrorCorrectionLevel::H(), 'ISO-8859-1', $candidate)->getMatrix();
            }
        }

        throw new ValidationException('logoPercent', 'No safe centered logo fits this symbol; use a smaller logo or omit it.');
    }

    private static function logoModules(int $modules, int $percent): int
    {
        $size = intdiv($modules * $percent, 100);
        // Odd dimension, exactly centered on the symbol's middle module.
        return $size % 2 === 0 ? $size - 1 : $size;
    }

    private static function centerIsSafe(Version $version, int $percent): bool
    {
        $n = $version->getDimensionForVersion();
        $size = self::logoModules($n, $percent);
        $start = intdiv($n - $size, 2);
        $end = $start + $size - 1;
        // Keep clear of all edge function patterns and reserve one white
        // module around the actual logo, hence at least three modules total.
        if ($size < 3 || $start < 10 || $end > $n - 11) {
            return false;
        }
        foreach ($version->getAlignmentPatternCenters() as $x) {
            foreach ($version->getAlignmentPatternCenters() as $y) {
                // Avoid 5x5 alignment patterns and their immediate vicinity.
                // Checking even the three omitted finder-corner positions is harmless.
                if ($x + 3 >= $start && $x - 3 <= $end && $y + 3 >= $start && $y - 3 <= $end) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function path(ByteMatrix $matrix, int $offset): string
    {
        $n = $matrix->getWidth();
        $path = '';
        for ($y = 0; $y < $n; ++$y) {
            for ($x = 0; $x < $n;) {
                if ($matrix->get($x, $y) !== 1) {
                    ++$x;
                    continue;
                }
                $start = $x;
                while ($x < $n && $matrix->get($x, $y) === 1) {
                    ++$x;
                }
                $run = $x - $start;
                $path .= 'M' . ($start + $offset) . ' ' . ($y + $offset) . 'h' . $run . 'v1h-' . $run . 'z';
            }
        }

        return $path;
    }

    /**
     * Return the centered white backing geometry in pixels, and the RGB logo
     * rows fitted inside it with a one-module white inset on all sides.
     */
    private static function logoGeometry(ByteMatrix $matrix, int $scale, int $border, LogoImage $logo, int $percent): array
    {
        $n = $matrix->getWidth();
        $size = self::logoModules($n, $percent);
        $boxStart = ($border + Renderer::QUIET_ZONE + intdiv($n - $size, 2)) * $scale;
        $boxPixels = $size * $scale;
        [$width, $height, $rows] = $logo->fit($boxPixels - 2 * $scale);

        return [$boxStart, $boxPixels, $boxStart + intdiv($boxPixels - $width, 2),
            $boxStart + intdiv($boxPixels - $height, 2), $width, $height, $rows];
    }

    public static function svg(ByteMatrix $matrix, int $scale, ?LogoImage $logo, int $percent, ?string $borderColor, int $border, array $details = []): string
    {
        $n = $matrix->getWidth();
        $side = ($n + 2 * (Renderer::QUIET_ZONE + $border)) * $scale;
        $borderPx = $border * $scale;
        $cardWidth = $details ? DetailsRenderer::width($side) : $side;
        $footer = $details ? DetailsRenderer::render($details, $cardWidth) : [];
        $cardHeight = $side + count($footer);
        $offset = intdiv($cardWidth - $side, 2);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="'
            . $cardWidth . '" height="' . $cardHeight . '" viewBox="0 0 ' . $cardWidth . ' ' . $cardHeight . '">';
        if ($footer) {
            $svg .= '<rect width="' . $cardWidth . '" height="' . $cardHeight . '" fill="#fff"/>'
                . '<g transform="translate(' . $offset . ' 0)">';
        }
        if ($borderColor !== null) {
            $svg .= '<rect width="' . $side . '" height="' . $side . '" fill="' . $borderColor . '"/>';
        }
        $svg .= '<rect x="' . $borderPx . '" y="' . $borderPx . '" width="' . ($side - 2 * $borderPx)
            . '" height="' . ($side - 2 * $borderPx) . '" fill="#fff"/>';
        $svg .= '<path d="' . self::path($matrix, $border + Renderer::QUIET_ZONE) . '" transform="scale(' . $scale
            . ')" shape-rendering="crispEdges" fill="#000"/>';
        if ($logo !== null) {
            [$box, $size, $x, $y, $width, $height, $rows] = self::logoGeometry($matrix, $scale, $border, $logo, $percent);
            $svg .= '<rect x="' . $box . '" y="' . $box . '" width="' . $size . '" height="' . $size . '" fill="#fff"/>';
            // Embed only our newly encoded RGB PNG; no raw file/metadata,
            // SVG markup or external references from the caller reach output.
            $svg .= '<image x="' . $x . '" y="' . $y . '" width="' . $width . '" height="' . $height
                . '" xlink:href="data:image/png;base64,' . base64_encode(self::pngRgb($width, $height, $rows)) . '"/>';
        }
        if ($footer) {
            $svg .= '</g><image x="0" y="' . $side . '" width="' . $cardWidth . '" height="' . count($footer)
                . '" xlink:href="data:image/png;base64,' . base64_encode(self::pngRgb($cardWidth, count($footer), $footer)) . '"/>';
        }
        return $svg . '</svg>';
    }

    public static function png(ByteMatrix $matrix, int $scale, ?LogoImage $logo, int $percent, ?string $borderColor, int $border, array $details = []): string
    {
        $n = $matrix->getWidth();
        $side = ($n + 2 * (Renderer::QUIET_ZONE + $border)) * $scale;
        $borderPx = $border * $scale;
        $pad = str_repeat("\xff", Renderer::QUIET_ZONE * $scale * 3);
        $borderPixel = $borderColor === null ? "\xff\xff\xff" : hex2bin(substr($borderColor, 1));
        $frame = str_repeat($borderPixel, $borderPx);
        $outerRow = str_repeat($borderPixel, $side);
        $quietRow = $frame . str_repeat("\xff", ($side - 2 * $borderPx) * 3) . $frame;

        $box = $size = $x = $y = $width = $height = 0;
        $imageRows = [];
        if ($logo !== null) {
            [$box, $size, $x, $y, $width, $height, $imageRows] = self::logoGeometry($matrix, $scale, $border, $logo, $percent);
        }
        $rows = array_fill(0, $borderPx, $outerRow);
        $rows = array_merge($rows, array_fill(0, Renderer::QUIET_ZONE * $scale, $quietRow));
        for ($my = 0; $my < $n; ++$my) {
            $line = $frame . $pad;
            for ($mx = 0; $mx < $n; ++$mx) {
                $line .= str_repeat($matrix->get($mx, $my) === 1 ? "\0" : "\xff", $scale * 3);
            }
            $line .= $pad . $frame;
            for ($dy = 0; $dy < $scale; ++$dy) {
                $py = ($border + Renderer::QUIET_ZONE + $my) * $scale + $dy;
                $row = $line;
                if ($logo !== null && $py >= $box && $py < $box + $size) {
                    $row = substr_replace($row, str_repeat("\xff", $size * 3), $box * 3, $size * 3);
                    if ($py >= $y && $py < $y + $height) {
                        $row = substr_replace($row, $imageRows[$py - $y], $x * 3, $width * 3);
                    }
                }
                $rows[] = $row;
            }
        }
        $rows = array_merge($rows, array_fill(0, Renderer::QUIET_ZONE * $scale, $quietRow), array_fill(0, $borderPx, $outerRow));

        if ($details) {
            $cardWidth = DetailsRenderer::width($side);
            $left = intdiv($cardWidth - $side, 2);
            $right = $cardWidth - $side - $left;
            if ($left || $right) {
                $l = str_repeat("\xff", $left * 3);
                $r = str_repeat("\xff", $right * 3);
                foreach ($rows as &$row) {
                    $row = $l . $row . $r;
                }
                unset($row);
            }
            $rows = array_merge($rows, DetailsRenderer::render($details, $cardWidth));

            return self::pngRgb($cardWidth, count($rows), $rows);
        }

        return self::pngRgb($side, $side, $rows);
    }

    private static function pngRgb(int $width, int $height, array $rows): string
    {
        $data = "\0" . implode("\0", $rows);
        $compressed = gzcompress($data, 6);
        if ($compressed === false) {
            throw new \RuntimeException('Could not compress the PNG image.');
        }

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . self::chunk('IDAT', $compressed)
            . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . hash('crc32b', $type . $data, true);
    }
}
