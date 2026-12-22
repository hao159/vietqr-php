<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

// Completely synthetic recipient; do not send money to this sample.
$qr = VietQR::create('VCB', '000000000000000', 123123, 'DEMO HD123')
    ->withDetails('NGUYỄN VĂN A');
$dir = dirname(__DIR__) . '/build/demo';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
file_put_contents($dir . '/vietqr-details-demo.png', $qr->png(8));
file_put_contents($dir . '/vietqr-details-demo.svg', $qr->svg(8));
