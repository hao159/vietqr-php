<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

$dir = dirname(__DIR__) . '/build/test-images';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
$samples = [
    'static' => VietQR::create('VCB', '0000000123456'),
    'dynamic' => VietQR::create('970415', '113366668888', '79000', 'Ung Ho Quy Vac Xin'),
    'card' => VietQR::card('970403', '9704031101234567', 250000, 'TEST CARD'),
    'vnd-large' => VietQR::create('MB', 'ABC0001234567890', '9999999999999', 'Hóa đơn thử 123'),
    'max-ref' => VietQR::create('970436', '0123456789012345678', 1, str_repeat('a',25), [
        'billNumber'=>str_repeat('B',25), 'reference'=>str_repeat('C',25),
    ]),
];
$manifest = [];
foreach ($samples as $name => $qr) {
    foreach ([4, 8, 16] as $scale) {
        $base = $name . '-' . $scale;
        file_put_contents($dir . '/' . $base . '.png', $qr->png($scale));
        file_put_contents($dir . '/' . $base . '.svg', $qr->svg($scale));
        $manifest[$base] = $qr->payload();
    }
}
file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'Generated ' . count($manifest) * 2 . " test images.\n";

// Independent scanner coverage of every styling mode, at min/common module
// sizes and a range of account/card/memo lengths. Nothing is sent to a bank.
$logo = file_get_contents(dirname(__DIR__) . '/examples/demo-logo.png');
$styledManifest = [];
$styles = [
    // name => [logoPercent (0 = no logo), borderColor (null = no border), borderWidth]
    'frame' => [0, '#145C58', 2],
    'logo' => [18, null, 0],
    'both' => [18, '#123456', 8],
    'small-logo' => [8, '#C15539', 1],
];
$samples['short'] = VietQR::create('VCB', '0');
$samples['long'] = VietQR::create('VCB', str_repeat('A', 19), '9999999999999', str_repeat('a', 25),
    ['billNumber' => str_repeat('B', 25), 'reference' => str_repeat('C', 25)]);
foreach ($samples as $name => $qr) {
    foreach ($styles as $style => $options) {
        [$percent, $color, $border] = $options;
        $styled = $percent === 0 ? $qr : $qr->withLogo($logo, $percent);
        if ($color !== null) {
            $styled = $styled->withBorder($color, $border);
        }
        foreach ([2, 8] as $scale) {
            $base = 'styled-' . $name . '-' . $style . '-' . $scale;
            file_put_contents($dir . '/' . $base . '.png', $styled->png($scale));
            file_put_contents($dir . '/' . $base . '.svg', $styled->svg($scale));
            $styledManifest[$base] = ['payload' => $qr->payload(), 'scale' => $scale, 'percent' => $percent,
                'border' => $border, 'color' => $color];
        }
    }
}
file_put_contents($dir . '/styled-manifest.json', json_encode($styledManifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'Generated ' . count($styledManifest) * 2 . " styled test images.\n";

// Optional details cards with text below the intact QR; source names are dummy.
$detailsManifest = [];
foreach ($samples as $name => $qr) {
    foreach ([2, 8] as $scale) {
        foreach ([false, true] as $branding) {
            $plain = $branding ? $qr->withLogo($logo)->withBorder('#145C58', 2) : $qr;
            $decorated = $plain->withDetails('NGUYỄN VĂN A', $branding ? ['bankLogo'=>$logo] : []);
            $base = 'details-' . $name . '-' . $scale . '-' . ($branding ? 'branded' : 'plain');
            file_put_contents($dir . '/' . $base . '.png', $decorated->png($scale));
            file_put_contents($dir . '/' . $base . '.svg', $decorated->svg($scale));
            file_put_contents($dir . '/' . $base . '-original.png', $plain->png($scale));
            $detailsManifest[$base] = $qr->payload();
        }
    }
}
file_put_contents($dir . '/details-manifest.json', json_encode($detailsManifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'Generated ' . count($detailsManifest) * 2 . " details card images.\n";
