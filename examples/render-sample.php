<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

// Synthetic account for documentation only. Do not send any money.
$qr = VietQR::create('VCB', '000000000000000', 150000, 'DEMO HD123');
$output = $argv[1] ?? (dirname(__DIR__) . '/build/demo');
if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
    throw new RuntimeException('Could not create demo directory.');
}

file_put_contents($output . '/vietqr-demo.png', $qr->png());
file_put_contents($output . '/vietqr-demo.svg', $qr->svg());
echo $qr->payload() . PHP_EOL;
