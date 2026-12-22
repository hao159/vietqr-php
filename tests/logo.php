<?php

declare(strict_types=1);

// Included from run.php, sharing same()/truth()/rejects().
use Hao159\VietQR\Internal\LogoImage;
use Hao159\VietQR\QrCode;
use Hao159\VietQR\VietQR;

function logoChunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . hash('crc32b', $type . $data, true);
}
function logoFixture(int $width, int $height, int $depth, int $color, string $raw, string $before = '', int $interlace = 0): string
{
    return "\x89PNG\r\n\x1a\n" . logoChunk('IHDR', pack('NNCCCCC', $width, $height, $depth, $color, 0, 0, $interlace))
        . $before . logoChunk('IDAT', gzcompress($raw)) . logoChunk('IEND', '');
}

// Verify actual pixel decoding (including alpha and palette, not only QR scans).
$rgba = logoFixture(2, 1, 8, 6, "\0\xff\0\0\xff\0\0\0\x80");
same(LogoImage::fromPng($rgba)->fit(2), [2, 1, ["\xff\0\0\x7f\x7f\x7f"]], 'RGBA composited on white');
$palette = logoFixture(2, 1, 1, 3, "\0\x40", logoChunk('PLTE', "\x14\x5c\x58\0\0\0") . logoChunk('tRNS', "\xff\0"));
same(LogoImage::fromPng($palette)->fit(2), [2, 1, ["\x14\x5c\x58\xff\xff\xff"]], '1-bit palette and alpha');
$gray = logoFixture(2, 1, 4, 0, "\0\x4f");
same(LogoImage::fromPng($gray)->fit(2), [2, 1, ["\x44\x44\x44\xff\xff\xff"]], '4-bit grayscale sample expansion');
$grayAlpha = logoFixture(1, 1, 8, 4, "\0\x44\0");
same(LogoImage::fromPng($grayAlpha)->fit(1), [1, 1, ["\xff\xff\xff"]], 'grayscale alpha');
$transparentRgb = logoFixture(1, 1, 8, 2, "\0\x12\x34\x56", logoChunk('tRNS', pack('nnn', 0x12,0x34,0x56)));
same(LogoImage::fromPng($transparentRgb)->fit(1), [1, 1, ["\xff\xff\xff"]], 'truecolor transparency');

// Exercise PNG filters 1 to 4 with independently chosen filtered bytes.
// Square RGB rows: [10,20,30;40,50,60], then [20,30,40;60,70,80].
$expectedPixels = ["\x0a\x14\x1e\x28\x32\x3c", "\x14\x1e\x28\x3c\x46\x50"];
foreach ([
    "\x01\x0a\x14\x1e\x1e\x1e\x1e" . "\x01\x14\x1e\x28\x28\x28\x28",
    "\x02\x0a\x14\x1e\x28\x32\x3c" . "\x02\x0a\x0a\x0a\x14\x14\x14",
    "\x00" . $expectedPixels[0] . "\x03\x0f\x14\x19\x1e\x1e\x1e",
    "\x00" . $expectedPixels[0] . "\x04\x0a\x0a\x0a\x14\x14\x14",
] as $raw) {
    same(LogoImage::fromPng(logoFixture(2, 2, 8, 2, $raw))->fit(2), [2, 2, $expectedPixels], 'PNG filter reversal');
}

// Public immutable style API. Even the matrix cache on the original should
// remain plain after accessing a branded clone in either order.
$demoLogo = file_get_contents(dirname(__DIR__) . '/examples/demo-logo.png');
$plain = VietQR::create('VCB', '000000000000000', 150000, 'DEMO HD123');
$plainPNG = $plain->png();
$plainSVG = $plain->svg();
$styled = $plain->withLogo($demoLogo)->withBorder('#145c58', 2);
$borderOnly = $plain->withBorder();
$logoOnly = $plain->withLogo($demoLogo, 8);
foreach ([$styled, $borderOnly, $logoOnly] as $style) {
    same($style->payload(), $plain->payload(), 'style does not alter the payment payload');
    same($style->parsed(), $plain->parsed(), 'style does not alter parsed payment details');
    truth($style->png() !== $plainPNG, 'style changes image');
    same(base64_decode($style->base64(), true), $style->png(), 'styled PNG base64');
    same(base64_decode(substr($style->dataUrl('svg'), strlen('data:image/svg+xml;base64,')), true), $style->svg(), 'styled SVG data URI');
}
same($plain->png(), $plainPNG, 'original PNG unchanged after styling clone');
same($plain->svg(), $plainSVG, 'original SVG unchanged after styling clone');
same($styled->png(), $plain->withBorder()->withLogo($demoLogo)->png(), 'order of style calls');
truth(strpos($styled->svg(), 'xlink:href="data:image/png;base64,') !== false, 'generated embedded logo only');
truth(strpos($styled->svg(), 'fill="#145C58"') !== false, 'normalized safe border color');
same(VietQR::generateQR(['accountNo'=>'0000000000', 'acqId'=>'970436', 'logo'=>'https://example.invalid/image.png'])['code'], '01', 'legacy body cannot fetch logo');

foreach ([0, 7, 19, 100, '18', 18.0, true] as $p) {
    rejects(static function () use ($plain, $demoLogo, $p) { $plain->withLogo($demoLogo, $p); }, 'logo percent limited', 'logoPercent');
}
foreach (['red', '#abc', '#12345678', '#FFFFFF" onload="x', '', 123] as $c) {
    rejects(static function () use ($plain, $c) { $plain->withBorder($c); }, 'border strict hex', 'borderColor');
}
foreach ([0, 9, 99, '2', 2.0, true] as $w) {
    rejects(static function () use ($plain, $w) { $plain->withBorder('#145C58', $w); }, 'border width limit', 'borderWidth');
}

// Invalid chunks and dimensions, non-PNG sources, compressed size and
// decoded-length abuse, unsupported profiles, palette references, filters.
$brokenCrc = $rgba;
$brokenCrc[29] = chr(ord($brokenCrc[29]) ^ 1);
$invalidLogos = [
    null, false, 123, '', 'https://example.invalid/logo.png', '/etc/passwd', '<svg onload="x"/>',
    substr($rgba, 0, -1), $brokenCrc, $rgba . 'extra',
    logoFixture(1025, 1, 8, 2, "\0"),
    logoFixture(1, 1, 16, 2, "\0\0\0\0\0\0\0"),
    logoFixture(1, 1, 8, 2, "\0\0\0\0", '', 1),
    logoFixture(1, 1, 8, 2, "\x05\0\0\0"),
    logoFixture(1, 1, 8, 2, str_repeat("\0", 8192)),
    logoFixture(1, 1, 8, 2, "\0\0"),
    logoFixture(1, 1, 1, 3, "\0\x80"),
    logoFixture(1, 1, 1, 3, "\0\x80", logoChunk('PLTE', "\0\0\0")),
    logoFixture(1, 1, 8, 2, "\0\0\0\0", logoChunk('BADX', '')),
    logoFixture(1, 1, 8, 2, "\0\0\0\0", logoChunk('acTL', pack('NN',1,1))),
    str_repeat("a", LogoImage::MAX_BYTES + 1),
];
foreach ($invalidLogos as $input) {
    rejects(static function () use ($plain, $input) { $plain->withLogo($input); }, 'invalid/unsafe logo rejected', 'logo');
}
