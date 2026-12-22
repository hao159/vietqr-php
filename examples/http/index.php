<?php

// Local-development sample only. Do not expose directly on the Internet.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== '/v2/generate') {
    reply(404, ['code'=>'01','desc'=>'Unknown route']);
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, ['code'=>'01','desc'=>'Use POST']);
    return;
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    reply(415, ['code'=>'01','desc'=>'Use application/json']);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, 4097);
if ($raw === false || strlen($raw) > 4096) {
    reply(413, ['code'=>'01','desc'=>'Body too large']);
    return;
}
try {
    $body = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
    if (!$body instanceof stdClass) {
        reply(400, ['code'=>'01','desc'=>'Expected a JSON object']);
        return;
    }
} catch (JsonException $e) {
    reply(400, ['code'=>'01','desc'=>'Invalid JSON']);
    return;
}

try {
    reply(200, VietQR::generateQR((array) $body));
} catch (Throwable $e) {
    // Never include payload or exception details in the HTTP response.
    reply(500, ['code'=>'01','desc'=>'Local QR generation failed']);
}
