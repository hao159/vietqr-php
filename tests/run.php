<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Hao159\VietQR\BankDirectory;
use Hao159\VietQR\QrCode;
use Hao159\VietQR\ValidationException;
use Hao159\VietQR\VietQR;
use Hao159\VietQR\Internal\Tlv;

$tests = 0;
function same($actual, $expected, string $why): void
{
    global $tests;
    ++$tests;
    if ($actual !== $expected) {
        // Do not echo sensitive payload data in general; these examples are fixtures.
        throw new RuntimeException('Mismatch: ' . $why . '\nExpected: ' . var_export($expected, true)
            . '\nActual: ' . var_export($actual, true));
    }
}
function truth(bool $value, string $why): void
{
    same($value, true, $why);
}
function rejects(callable $f, string $why, ?string $field = null): void
{
    global $tests;
    ++$tests;
    try {
        $f();
    } catch (ValidationException $e) {
        if ($field !== null && $field !== $e->field()) {
            throw new RuntimeException('Wrong validation field: ' . $why);
        }

        return;
    }
    throw new RuntimeException('Unexpected valid input: ' . $why);
}

// Public golden vector: VietQR.io former API /v2/generate response.
// https://www.vietqr.io/generate
$casso = '00020101021238560010A0000007270126000697041501121133666688880208QRIBFTTA53037045405790005802VN62220818Ung Ho Quy Vac Xin63043ACF';
// NAPAS QR Switching v1.5.2 sections 6.3.2 and 6.3.3, published sample values.
$card = '00020101021138600010A00000072701300006970403011697040311012345670208QRIBFTTC53037045802VN63044F52';
$dynamic = '00020101021238570010A00000072701270006970403011300110123456780208QRIBFTTA530370454061800005802VN62340107NPS68690819thanh toan don hang63042E2E';
// Static account example 6.3.1 in the circulated document has a typo: it
// declares 12 digits for a 13-digit account. Reject the malformed sample,
// and use a corrected independently recomputed CRC for our static fixture.
$badStatic = '00020101021138570010A00000072701270006970403011200110123456780208QRIBFTTA53037045802VN6304F4E5';
$static = '00020101021138570010A00000072701270006970403011300110123456780208QRIBFTTA53037045802VN63049E6F';

same(Tlv::crc('123456789'), '29B1', 'CCITT-FALSE standard check');
same(VietQR::create('ICB', '113366668888', '79000', 'Ung Ho Quy Vac Xin')->payload(), $casso, 'former API payload');
same(VietQR::card('STB', '9704031101234567')->payload(), $card, 'static card');
same(VietQR::create('970403', '0011012345678', 180000, 'thanh toan don hang', ['billNumber' => 'NPS6869'])->payload(), $dynamic, 'dynamic account/Bill Number');
same(VietQR::create('970403', '0011012345678')->payload(), $static, 'corrected static account');
truth(!VietQR::isValid($badStatic), 'reject published inconsistent TLV length');
foreach ([$casso, $card, $dynamic, $static] as $p) {
    truth(VietQR::isValid($p), 'valid golden QR');
    truth(VietQR::verifyCrc($p), 'valid golden CRC');
    same((string) QrCode::fromPayload($p), $p, 'original data unchanged by parser');
}
same(VietQR::parse($casso)['amount'], '79000', 'amount is decimal string');
same(VietQR::parse($casso)['bankBin'], '970415', 'routing');
same(VietQR::parse($dynamic)['billNumber'], 'NPS6869', 'nested bill');
same(VietQR::parse($static)['accountNo'], '0011012345678', 'leading zeros preserved');
same(VietQR::parse($static)['amount'], null, 'no amount tag');
same(VietQR::parse($static)['dynamic'], false, 'static');
same(VietQR::parse($card)['accountNo'], null, 'card is not account');
same(VietQR::parse($card)['cardNumber'], '9704031101234567', 'card number preserved');
same(VietQR::parse($card)['serviceCode'], 'QRIBFTTC', 'correct card service');

$accent = VietQR::create('vcb', '0000000123456', 1000, 'Đăng ký hóa đơn số 8');
same($accent->parsed()['addInfo'], 'Dang ky hoa don so 8', 'deterministic accents');
same(VietQR::create('VCB', '0012345', null, "Hoa\u{0300}ng")->parsed()['addInfo'], 'Hoang', 'decomposed Unicode');
same(VietQR::create('VCB', 'ABC001234-5', 1000, 'Invoice A-1')->parsed()['accountNo'], 'ABC001234-5', 'virtual account preserved');
same(VietQR::create('VCB', '0012345', 0)->parsed()['amount'], null, 'zero omitted');
same(VietQR::create('VCB', '0012345', '00000123')->parsed()['amount'], '123', 'amount canonicalized');
same(VietQR::create('VCB', '0012345', '9999999999999')->parsed()['amount'], '9999999999999', '13 digit boundary');
same(VietQR::create('VCB', '0012345', 1000, '', ['mode' => 'static'])->parsed()['dynamic'], false, 'static with fixed amount');
same(VietQR::create('VCB', '0012345', null, '', ['mode' => 'dynamic'])->parsed()['dynamic'], true, 'explicit dynamic no amount');
same(VietQR::card('970403', '9704031101234567', 2000, 'CARD')->parsed()['amount'], '2000', 'dynamic card');
same(VietQR::create(970436, '0012345', 10)->parsed()['bankBin'], '970436', 'integer bank BIN');
same(VietQR::create('999999', '0012345')->parsed()['bankBin'], '999999', 'explicit unlisted BIN remains possible');

foreach ([false, 1.2, 100000.0, '10.0', '1e3', -1, '-1', '100 000', '', '10000000000000', [], new stdClass()] as $v) {
    rejects(static function () use ($v) { VietQR::create('VCB', '00000001', $v); }, 'invalid amount', 'amount');
}
foreach ([false, 123456, '', '12345678901234567890', ' 000123', '000123 ', '00<script>', 'Đ0001', "000\n1", [], new stdClass()] as $v) {
    rejects(static function () use ($v) { VietQR::create('VCB', $v); }, 'invalid account', 'accountNo');
}
foreach (['not-a-bank', '97043', 970436.0, true, [], '9704367', ' 970436'] as $v) {
    rejects(static function () use ($v) { VietQR::create($v, '123456'); }, 'invalid bank', 'acqId');
}
foreach ([12345, '97040312345', '9704361101234567', '970403ABC1234567', '97040311111111111111'] as $v) {
    rejects(static function () use ($v) { VietQR::card('STB', $v); }, 'invalid card', 'cardNumber');
}
foreach (["\x80", "a\n", 'Pay 😀', str_repeat('a', 26), '  ', [], 123] as $v) {
    rejects(static function () use ($v) { VietQR::create('VCB', '123456', null, $v); }, 'invalid memo', 'addInfo');
}
rejects(static function () { VietQR::create('VCB', '123456', null, '***'); }, 'reserved prompt marker', 'addInfo');
same(VietQR::create('VCB', '123456', null, str_repeat('a', 25))->parsed()['addInfo'], str_repeat('a', 25), 'max memo');
same(VietQR::create('VCB', '123456', null, str_repeat('ấ', 25))->parsed()['addInfo'], str_repeat('a', 25), 'measure normalized bytes rather than original UTF-8 bytes');
rejects(static function () { VietQR::create('VCB', '123456', null, '', ['mode' => 12]); }, 'invalid mode', 'mode');
rejects(static function () { VietQR::create('VCB', '123456', null, '', ['billNumer' => 'x']); }, 'typo option', 'options');
rejects(static function () { VietQR::create('VCB', '123456', null, str_repeat('a', 25), [
    'billNumber' => str_repeat('b', 25), 'reference' => str_repeat('c', 25), 'customerLabel' => str_repeat('d', 25),
]); }, 'nested length overflow', 'additionalData');
$additional = VietQR::create('VCB', '123456', 90, 'A', ['billNumber' => 'HD12', 'mobileNumber' => '0123', 'reference' => 'REF', 'customerLabel' => 'CUSTOMER'])->parsed();
same($additional['additionalData'], ['01'=>'HD12','02'=>'0123','05'=>'REF','06'=>'CUSTOMER','08'=>'A'], 'additional data correct tag order');

$prefix = substr($static, 0, -8);
foreach ([$static . '00', substr($static, 0, -1), substr($static, 0, -4) . '0000',
    substr_replace($static, '1', 39, 1), 'not QR', '', [], null, 123, str_repeat('A', 1025)] as $p) {
    truth(!VietQR::isValid($p), 'invalid/unbounded payload');
}
foreach ([
    Tlv::appendChecksum($prefix . Tlv::encode('54', '0')),
    Tlv::appendChecksum($prefix . Tlv::encode('54', '1.5')),
    Tlv::appendChecksum($prefix . Tlv::encode('53', '704')),
    Tlv::appendChecksum($prefix . Tlv::encode('62', '0801A0801B')),
    Tlv::appendChecksum($prefix . Tlv::encode('62', '0800')),
    Tlv::appendChecksum($prefix . '6205A'),
    Tlv::appendChecksum($prefix . Tlv::encode('55', '01')),
    Tlv::appendChecksum($prefix . Tlv::encode('26', 'alternate account')),
    Tlv::appendChecksum(str_replace('QRIBFTTA', 'QRPUSH  ', $prefix)),
    Tlv::appendChecksum(str_replace('A000000727', 'A000000728', $prefix)),
    Tlv::appendChecksum(str_replace('5303704', '5303840', $prefix)),
    Tlv::appendChecksum(str_replace('5802VN', '5802XX', $prefix)),
    Tlv::appendChecksum(str_replace('010211', '010213', $prefix)),
    Tlv::appendChecksum(str_replace('3857', '3858', $prefix)),
    Tlv::appendChecksum($prefix . '6304ABCD' . '62050801Q'),
] as $p) {
    truth(VietQR::verifyCrc($p), 'intentionally recomputed checksum (not structural validation)');
    truth(!VietQR::isValid($p), 'reject malformed/unsupported recomputed CRC');
}
same(VietQR::parse(Tlv::appendChecksum($prefix . Tlv::encode('54', '1000.')))['amount'], '1000', 'parse allowed trailing decimal mark');
same(VietQR::parse(Tlv::appendChecksum($prefix . Tlv::encode('59', 'UNVERIFIED')))['merchantName'], 'UNVERIFIED', 'optional metadata');
truth(!VietQR::verifyCrc(['payload']), 'CRC type safety');

// Directory: no fuzzy guess, duplicate routing and alias collisions rejected.
same(VietQR::banks()->resolve('Viet com Bank'), '970436', 'normalized alias');
same(VietQR::banks()->resolve('VI CASSO'), '971022', 'shared BIN as alias');
same(VietQR::banks()->find('970436')['code'], 'VCB', 'find known');
same(VietQR::banks()->find('999999'), null, 'unknown lookup');
same(count(VietQR::banks()->all()), 77, 'reviewed directory count');
foreach (VietQR::banks()->all() as $entry) {
    same(VietQR::banks()->resolve($entry['code']), $entry['bin'], 'directory code');
    same(VietQR::banks()->resolve($entry['name']), $entry['bin'], 'directory name');
    foreach ($entry['aliases'] as $alias) {
        same(VietQR::banks()->resolve($alias), $entry['bin'], 'directory alias');
    }
}
$custom = new BankDirectory([['bin'=>'999001','code'=>'EX01','name'=>'Example Bank']]);
same($custom->resolve('Example Bank'), '999001', 'custom local directory');
foreach ([
    [['bin'=>'999001','code'=>'EX','name'=>'X'], ['bin'=>'999001','code'=>'DIFF','name'=>'Y']],
    [['bin'=>'999001','code'=>'EX','name'=>'X'], ['bin'=>'999002','code'=>'E-X','name'=>'Y']],
    [['bin'=>'foo','code'=>'EX','name'=>'X']],
    [['bin'=>'999001','code'=>'12345','name'=>'X']],
] as $entries) {
    rejects(static function () use ($entries) { new BankDirectory($entries); }, 'directory must be unambiguous');
}

// Deprecated API v2 migration input/response.
$body = ['accountNo'=>'113366668888','accountName'=>'QUY VAC XIN PHONG CHONG COVID','acqId'=>970415,
    'amount'=>'79000','addInfo'=>'Ung Ho Quy Vac Xin','format'=>'text','template'=>'compact'];
$res = VietQR::generateQR($body);
same($res['code'], '00', 'compatible success code');
same($res['data']['qrCode'], $casso, 'compatible payload');
same($res['data']['acqId'], '970415', 'compatible BIN string');
same($res['data']['acpId'], 970415, 'documented legacy typo alias');
same($res['data']['accountName'], $body['accountName'], 'echo provided name only');
truth(strpos($res['data']['qrDataURL'], 'data:image/png;base64,') === 0, 'compatible image URI');
$svgRes = VietQR::generateQR(array_merge($body, ['media'=>'svg','accountName'=>'Nguyễn Văn A']));
same($svgRes['data']['accountName'], 'NGUYEN VAN A', 'normalized legacy account name');
truth(strpos($svgRes['data']['qrDataURL'], 'data:image/svg+xml;base64,') === 0, 'SVG migration format');
$compatStatic = VietQR::generateQR(['accountNo'=>'000123456','acqId'=>'970436']);
same($compatStatic['code'], '00', 'missing optional fields accepted');
same(VietQR::parse($compatStatic['data']['qrCode'])['amount'], null, 'compat static');
same($compatStatic['data']['accountName'], '', 'name never invented');
foreach ([
    [[], '01'],
    [['acqId'=>'970436'], '11'],
    [['accountNo'=>'000123456'], '12'],
    [array_merge($body, ['accountNo'=>123456]), '21'],
    [array_merge($body, ['accountNo'=>'ABC123456']), '21'],
    [array_merge($body, ['acqId'=>'VCB']), '22'],
    [array_merge($body, ['accountName'=>'AB']), '23'],
    [array_merge($body, ['amount'=>'-10']), '24'],
    [array_merge($body, ['addInfo'=>'A-B']), '25'],
    [array_merge($body, ['template'=>'custom_remote']), '01'],
    [array_merge($body, ['media'=>'jpg']), '01'],
    [array_merge($body, ['ammount'=>'79000']), '01'],
    [array_merge($body, ['format'=>'pdf']), '01'],
] as $case) {
    same(VietQR::generateQR($case[0])['code'], $case[1], 'legacy error code');
}

// Rendering boundaries and native binary formats.
$qr = QrCode::fromPayload($casso);
$png = $qr->png();
same(substr($png, 0, 8), "\x89PNG\r\n\x1a\n", 'PNG signature');
truth(strpos($qr->svg(), '<svg xmlns="http://www.w3.org/2000/svg"') === 0, 'SVG signature');
same(base64_decode($qr->base64(), true), $png, 'base64 roundtrip');
same(base64_decode(substr($qr->dataUrl('svg'), strlen('data:image/svg+xml;base64,')), true), $qr->svg(), 'SVG data URL');
foreach ([0, 1, 17, 8.0, '8', true, -1] as $v) {
    rejects(static function () use ($qr, $v) { $qr->png($v); }, 'reject invalid render scale', 'scale');
}
rejects(static function () use ($qr) { $qr->dataUrl('text/html'); }, 'reject unknown media', 'media');

// Deterministic generated property cases: randomized lengths, money and text.
mt_srand(20261221);
for ($i = 0; $i < 128; ++$i) {
    $bank = '970436';
    $account = '0' . str_repeat((string) ($i % 10), 1 + $i % 18);
    $vnd = (string) mt_rand(1, 99999999);
    $memo = 'TEST ' . $i;
    $p = VietQR::create($bank, $account, $vnd, $memo)->payload();
    $decoded = VietQR::parse($p);
    same($decoded['accountNo'], $account, 'property account');
    same($decoded['amount'], $vnd, 'property amount');
    same($decoded['addInfo'], $memo, 'property memo');
    truth(VietQR::verifyCrc($p), 'property CRC');
    truth(!VietQR::isValid(substr($p, 0, -1) . ($p[strlen($p)-1] === '0' ? '1' : '0')), 'property mutated CRC');
}

require __DIR__ . '/logo.php';
require __DIR__ . '/details.php';
require __DIR__ . '/bank-metadata.php';

fwrite(STDOUT, "PASS: $tests checks\n");
