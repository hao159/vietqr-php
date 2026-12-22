<?php

declare(strict_types=1);

// Included by tests/run.php. No assets are downloaded.
$directory = \Hao159\VietQR\VietQR::banks();
same(count($directory->all()), 77, 'routing BIN count remains 77');
$meta = json_decode(file_get_contents(dirname(__DIR__) . '/data/bank-metadata.json'), true, 32, JSON_THROW_ON_ERROR);
same(count($meta), 77, 'metadata uses one canonical BIN per routing record');
$logoRefs = 0;
$circleRefs = 0;
foreach ($directory->all() as $entry) {
    $bin = $entry['bin'];
    truth(isset($meta[$bin]), 'routing record has matching metadata');
    truth(is_string($directory->fullName($bin)) && $directory->fullName($bin) !== '', 'non-empty display name');
    $logos = $directory->logos($bin);
    truth(is_array($logos), 'metadata found by exact BIN');
    foreach (['rectangle', 'circle'] as $shape) {
        foreach (['png', 'svg'] as $format) {
            $url = $directory->logoUrl($bin, $shape, $format);
            same($url, $logos[$shape][$format], 'lookup and structured logo references agree');
            if ($shape === 'rectangle') {
                truth($url !== null, 'every canonical BIN has a rectangular reference');
            }
            if ($url !== null) {
                truth(preg_match('#\\Ahttps://cdn\\.vietqr\\.io/(?:img|bank-assets/round)/[A-Za-z0-9._%/-]+\\.' . $format . '\\z#D', $url) === 1, 'reference uses documented HTTPS asset host');
                ++$logoRefs;
                if ($shape === 'circle') {
                    ++$circleRefs;
                }
            }
        }
    }
}
same($logoRefs, 294, 'canonical logo reference count');
same($circleRefs, 140, '70 canonical BINs have circle PNG and SVG');
same($directory->logoUrl('VCB'), 'https://cdn.vietqr.io/img/VCB.png', 'VCB logo URL');
same($directory->logoUrl('VCBNeo'), 'https://cdn.vietqr.io/img/VCBNeo.png', 'new brand logo reference, never VCB parent bank');
same($directory->logoUrl('STB'), 'https://cdn.vietqr.io/img/SACOMBANK.png', 'explicit path not guessed from code');
same($directory->logoUrl('IBK - HN'), 'https://cdn.vietqr.io/img/IBK.png', 'shared image URL independent of routing');
same($directory->logoUrl('IBK - HCM', 'circle', 'svg'), 'https://cdn.vietqr.io/bank-assets/round/970456.svg', 'branch-specific circle reference');
same($directory->logoUrl('VICASSO'), 'https://cdn.vietqr.io/img/VICASSO.png', 'explicit wallet brand kept separate');
same($directory->logoUrl('VI CASSO', 'circle'), 'https://cdn.vietqr.io/bank-assets/round/VICASSO.png', 'shared BIN with explicit alias and round variant');
same($directory->logoUrl('971022'), 'https://cdn.vietqr.io/img/BAOKIM.png', 'ambiguous numeric BIN chooses canonical organisation');
same($directory->logoUrl('Ubank', 'circle'), null, 'source has no round logo');
same($directory->logoUrl('999999'), null, 'unlisted BIN does not fabricate asset path');
same($directory->fullName('999999'), null, 'unknown BIN not named');
same($directory->fullName('STB'), 'Ngân hàng TMCP Sài Gòn Tài Lộc', 'updated bank name');
same($directory->fullName('GPB'), 'Ngân hàng Thương mại TNHH MTV Kỷ Nguyên Thịnh Vượng', 'bank-owned source overrides stale full name');
same($directory->resolve('Sài Gòn Tài Lộc'), '970403', 'new trade name unchanged routing');
same($directory->resolve('Sài Gòn Thương Tín'), '970403', 'old name unchanged routing');
same($directory->resolve('VCBNeo'), '970444', 'new brand unchanged routing');
same($directory->resolve('CBBank'), '970444', 'old brand remains compatible');
same($directory->resolve('BVBank'), '970454', 'new short name unchanged routing');
same($directory->resolve('VietCapitalBank'), '970454', 'legacy short name unchanged routing');
same($directory->resolve('Timo'), '963388', 'provider-specific routing unchanged, separate BVBank route documented');
same($directory->resolve('VCB'), '970436', 'parent bank never confused with VCBNeo');
$privateDirectory = new \Hao159\VietQR\BankDirectory([['bin'=>'970436', 'code'=>'TESTBANK', 'name'=>'My local bank']]);
same($privateDirectory->logoUrl('TESTBANK'), null, 'custom directory does not silently attach published logo');
same($privateDirectory->fullName('TESTBANK'), 'My local bank', 'custom directory display name respected');
rejects(static function () use ($directory) { $directory->logoUrl('VCB', '../'); }, 'reject unknown logo shape', 'logoShape');
rejects(static function () use ($directory) { $directory->logoUrl('VCB', 'circle', 'jpg'); }, 'reject unknown logo format', 'logoFormat');
