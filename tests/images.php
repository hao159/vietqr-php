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
