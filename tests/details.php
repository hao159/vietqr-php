<?php
declare(strict_types=1);

use Hao159\VietQR\VietQR;
use Hao159\VietQR\Internal\DetailsRenderer;

$dq = VietQR::create('VCB', '000000000000000', '9999999999999', 'DEMO 123');
$name = 'NGUYỄN VĂN A';
$card = $dq->withDetails($name);
same($card->payload(), $dq->payload(), 'details do not change payment payload');
same($card->parsed(), $dq->parsed(), 'details not part of parsed payment');
truth($card->png() !== $dq->png(), 'details PNG opt-in');
truth($card->svg() !== $dq->svg(), 'details SVG opt-in');
same($dq->withDetails(null, ['bankName'=>false,'accountName'=>false,'accountNo'=>false,'amount'=>false,'addInfo'=>false])->png(), $dq->png(), 'disabled details unmodified');
same($dq->withDetails("NGUYE\u{0302}\u{0303}N VĂN A")->png(), $card->png(), 'decomposed Vietnamese is normalized');
same(DetailsRenderer::fields($dq->parsed(), $name, [])[0], ['SỐ TIỀN (VND)', '9.999.999.999.999 VNĐ', true], 'exact decimal display');
same(DetailsRenderer::fields($dq->parsed(), $name, ['amount'=>false,'addInfo'=>false,'accountName'=>false,'bankName'=>false]), [['Số tài khoản','000000000000000',false]], 'individual switches and leading zeros');
$staticDetails = DetailsRenderer::fields(VietQR::create('999999','DEMO000')->parsed(), null, []);
same($staticDetails, [['Số tài khoản','DEMO000',false], ['Ngân hàng','BIN 999999',false]], 'unknown BIN and absent values');
$cardDetails = DetailsRenderer::fields(VietQR::card('970403','9704031101234567')->parsed(), null, ['bankName'=>false]);
same($cardDetails, [['Số thẻ','9704031101234567',false]], 'card label');
foreach ([123, '', '   ', "X\nY", "\xff", str_repeat('A',101), '姓名'] as $bad) {
    rejects(static function () use ($dq, $bad) {$dq->withDetails($bad);}, 'unsafe/unsupported name','accountName');
}
foreach ([['amount'=>'false'],['notAField'=>true],['accountNo'=>1]] as $opts) {
    rejects(static function () use ($dq, $opts) {$dq->withDetails(null,$opts);}, 'unsafe option','details');
}
$injected = $dq->withDetails('<script>alert(1)</script>')->svg();
truth(strpos($injected,'<script>')===false, 'display text cannot inject markup');
$logo = file_get_contents(dirname(__DIR__) . '/examples/demo-logo.png');
$withBankLogo = $dq->withDetails($name, ['bankLogo'=>$logo]);
same($withBankLogo->payload(),$dq->payload(),'footer logo never changes payload');
truth($withBankLogo->png() !== $card->png(), 'footer logo displayed independently');
rejects(static function () use ($dq) {$dq->withDetails(null,['bankLogo'=>'https://example.com/bank.png']);}, 'no URL read for bank logo');
