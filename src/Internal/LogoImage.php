<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\ValidationException;

/**
 * @internal Bounded, non-interlaced PNG decoder for logo pixels.
 * We do not pass any untrusted chunks, XML, filenames or URLs through to output.
 */
final class LogoImage
{
    public const MAX_BYTES = 2097152;
    public const MAX_SIDE = 1024;

    private int $width;
    private int $height;
    /** @var string[] RGB scanlines, composited on white */
    private array $rows;

    private function __construct(int $width, int $height, array $rows)
    {
        $this->width = $width;
        $this->height = $height;
        $this->rows = $rows;
    }

    private static function invalid(): ValidationException
    {
        return new ValidationException('logo', 'Use a valid non-interlaced PNG (up to 1024 x 1024 pixels and 2 MiB, 8-bit or lower channels).');
    }

    public static function fromPng($bytes): self
    {
        if (!is_string($bytes) || strlen($bytes) > self::MAX_BYTES || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            throw self::invalid();
        }

        $length = strlen($bytes);
        $offset = 8;
        $header = null;
        $palette = null;
        $transparency = null;
        $compressed = '';
        $hasData = false;
        $dataEnded = false;
        $ended = false;
        $chunks = 0;

        while ($offset < $length) {
            if (++$chunks > 2048 || $length - $offset < 12) {
                throw self::invalid();
            }
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            $type = substr($bytes, $offset + 4, 4);
            if ($size < 0 || $size > $length - $offset - 12 || !preg_match('/\A[A-Za-z]{2}[A-Z][A-Za-z]\z/D', $type)) {
                throw self::invalid();
            }
            $data = substr($bytes, $offset + 8, $size);
            $crc = substr($bytes, $offset + 8 + $size, 4);
            if (!hash_equals(hash('crc32b', $type . $data, true), $crc)) {
                throw self::invalid();
            }
            $offset += 12 + $size;

            if ($type === 'IHDR') {
                if ($header !== null || $chunks !== 1 || $size !== 13) {
                    throw self::invalid();
                }
                $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $data);
                $width = $header['width'];
                $height = $header['height'];
                if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE
                    || $header['compression'] !== 0 || $header['filter'] !== 0 || $header['interlace'] !== 0
                    || !isset([0 => true, 2 => true, 3 => true, 4 => true, 6 => true][$header['color']])
                    || !in_array($header['depth'], in_array($header['color'], [0, 3], true) ? [1, 2, 4, 8] : [8], true)
                ) {
                    throw self::invalid();
                }
                continue;
            }
            if ($header === null) {
                throw self::invalid();
            }
            if ($hasData && $type !== 'IDAT') {
                $dataEnded = true;
            }

            if ($type === 'PLTE') {
                if ($hasData || $palette !== null || $transparency !== null || $size === 0 || $size > 768 || $size % 3 !== 0
                    || in_array($header['color'], [0, 4], true)
                    || ($header['color'] === 3 && intdiv($size, 3) > (1 << $header['depth']))
                ) {
                    throw self::invalid();
                }
                $palette = $data;
            } elseif ($type === 'tRNS') {
                if ($hasData || $transparency !== null) {
                    throw self::invalid();
                }
                if ($header['color'] === 3) {
                    if ($palette === null || $size < 1 || $size > intdiv(strlen($palette), 3)) {
                        throw self::invalid();
                    }
                    $transparency = $data;
                } elseif ($header['color'] === 0 || $header['color'] === 2) {
                    $samples = $header['color'] === 0 ? 1 : 3;
                    if ($size !== $samples * 2) {
                        throw self::invalid();
                    }
                    $transparency = array_values(unpack('n*', $data));
                    foreach ($transparency as $sample) {
                        if ($sample >= (1 << $header['depth'])) {
                            throw self::invalid();
                        }
                    }
                } else {
                    throw self::invalid();
                }
            } elseif ($type === 'IDAT') {
                if ($dataEnded || ($header['color'] === 3 && $palette === null)) {
                    throw self::invalid();
                }
                $hasData = true;
                $compressed .= $data;
            } elseif ($type === 'IEND') {
                if ($size !== 0 || !$hasData || $offset !== $length) {
                    throw self::invalid();
                }
                $ended = true;
                break;
            } elseif ((ord($type[0]) & 32) === 0 || in_array($type, ['acTL', 'fcTL', 'fdAT'], true)) {
                // Unknown critical chunks and animation are outside our PNG profile.
                throw self::invalid();
            }
            // Other ancillary metadata is ignored, never passed to output.
        }

        if (!$ended || $compressed === '') {
            throw self::invalid();
        }

        $width = $header['width'];
        $height = $header['height'];
        $depth = $header['depth'];
        $color = $header['color'];
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$color];
        $rowBytes = intdiv($width * $channels * $depth + 7, 8);
        $bpp = intdiv($channels * $depth + 7, 8);
        $expected = ($rowBytes + 1) * $height;
        // A dimension limit alone does not stop a deflate bomb. Bound the actual
        // decompressed bytes to the exact expected scanline length.
        $raw = @gzuncompress($compressed, $expected);
        if ($raw === false || strlen($raw) !== $expected) {
            throw self::invalid();
        }

        $rows = [];
        $previous = str_repeat("\0", $rowBytes);
        for ($y = 0; $y < $height; ++$y) {
            $start = $y * ($rowBytes + 1);
            $filter = ord($raw[$start]);
            $line = substr($raw, $start + 1, $rowBytes);
            if ($filter > 4) {
                throw self::invalid();
            }
            if ($filter !== 0) {
                for ($i = 0; $i < $rowBytes; ++$i) {
                    $a = $i >= $bpp ? ord($line[$i - $bpp]) : 0;
                    $b = ord($previous[$i]);
                    $c = $i >= $bpp ? ord($previous[$i - $bpp]) : 0;
                    if ($filter === 1) {
                        $predict = $a;
                    } elseif ($filter === 2) {
                        $predict = $b;
                    } elseif ($filter === 3) {
                        $predict = intdiv($a + $b, 2);
                    } else {
                        $predict = self::paeth($a, $b, $c);
                    }
                    $line[$i] = chr((ord($line[$i]) + $predict) & 255);
                }
            }
            $previous = $line;
            if ($color === 2 && $transparency === null) {
                $rows[] = $line;
                continue;
            }

            $rgb = '';
            $mask = (1 << $depth) - 1;
            for ($x = 0; $x < $width; ++$x) {
                if ($color === 0 || $color === 3) {
                    $bit = $x * $depth;
                    $sample = (ord($line[intdiv($bit, 8)]) >> (8 - $depth - $bit % 8)) & $mask;
                    if ($color === 0) {
                        $r = $g = $b = intdiv(255 * $sample + intdiv($mask, 2), $mask);
                        $a = $transparency !== null && $transparency[0] === $sample ? 0 : 255;
                    } else {
                        $p = $sample * 3;
                        if ($p + 2 >= strlen($palette)) {
                            throw self::invalid();
                        }
                        $r = ord($palette[$p]);
                        $g = ord($palette[$p + 1]);
                        $b = ord($palette[$p + 2]);
                        $a = $transparency !== null && $sample < strlen($transparency) ? ord($transparency[$sample]) : 255;
                    }
                } elseif ($color === 4) {
                    $r = $g = $b = ord($line[$x * 2]);
                    $a = ord($line[$x * 2 + 1]);
                } else {
                    $p = $x * $channels;
                    $r = ord($line[$p]);
                    $g = ord($line[$p + 1]);
                    $b = ord($line[$p + 2]);
                    $a = $color === 6 ? ord($line[$p + 3])
                        : ($transparency !== null && $transparency === [$r, $g, $b] ? 0 : 255);
                }

                // Flatten opacity onto the white logo backing, without GD.
                $rgb .= chr(self::onWhite($r, $a)) . chr(self::onWhite($g, $a)) . chr(self::onWhite($b, $a));
            }
            $rows[] = $rgb;
        }

        return new self($width, $height, $rows);
    }

    private static function onWhite(int $value, int $alpha): int
    {
        return intdiv($value * $alpha + 255 * (255 - $alpha) + 127, 255);
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    /**
     * Resize to fit a square, keeping aspect ratio. Area averages for
     * downsampling keep small logos legible; use nearest samples for upscaling.
     *
     * @return array{0:int,1:int,2:string[]}
     */
    public function fit(int $side): array
    {
        $largest = max($this->width, $this->height);
        $width = max(1, (int) round($side * $this->width / $largest));
        $height = max(1, (int) round($side * $this->height / $largest));
        if ($width === $this->width && $height === $this->height) {
            return [$width, $height, $this->rows];
        }
        $rows = [];
        for ($y = 0; $y < $height; ++$y) {
            $top = intdiv($y * $this->height, $height);
            $bottom = max($top + 1, intdiv(($y + 1) * $this->height, $height));
            $line = '';
            for ($x = 0; $x < $width; ++$x) {
                $left = intdiv($x * $this->width, $width);
                $right = max($left + 1, intdiv(($x + 1) * $this->width, $width));
                $r = $g = $b = 0;
                for ($sy = $top; $sy < $bottom; ++$sy) {
                    for ($sx = $left; $sx < $right; ++$sx) {
                        $i = $sx * 3;
                        $r += ord($this->rows[$sy][$i]);
                        $g += ord($this->rows[$sy][$i + 1]);
                        $b += ord($this->rows[$sy][$i + 2]);
                    }
                }
                $count = ($bottom - $top) * ($right - $left);
                $half = intdiv($count, 2);
                $line .= chr(intdiv($r + $half, $count)) . chr(intdiv($g + $half, $count)) . chr(intdiv($b + $half, $count));
            }
            $rows[] = $line;
        }

        return [$width, $height, $rows];
    }
}
