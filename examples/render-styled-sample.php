<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

// Synthetic account for demonstration only. Do not send any money.
$qr = VietQR::create('VCB', '000000000000000', 150000, 'DEMO HD123');
$logo = file_get_contents(__DIR__ . '/demo-logo.png');
if ($logo === false) {
    throw new RuntimeException('Could not read the bundled demo logo.');
}
$output = $argv[1] ?? (dirname(__DIR__) . '/build/demo');
if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
    throw new RuntimeException('Could not create demo directory.');
}

$styled = $qr->withLogo($logo)->withBorder('#145C58', 2);
file_put_contents($output . '/vietqr-styled-demo.png', $styled->png());
file_put_contents($output . '/vietqr-styled-demo.svg', $styled->svg());
echo $styled->payload() . PHP_EOL;
