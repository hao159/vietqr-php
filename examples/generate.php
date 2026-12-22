<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

// Demonstration data only. Never send funds to example routing details.
$qr = VietQR::create('VCB', '001234567890', 150000, 'TEST HD123');
echo $qr->payload() . PHP_EOL;
echo json_encode($qr->parsed(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
