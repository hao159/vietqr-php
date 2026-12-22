# VietQR PHP

[![PHP CI](https://github.com/hao159/vietqr-php/actions/workflows/ci.yml/badge.svg)](https://github.com/hao159/vietqr-php/actions/workflows/ci.yml)

![Offline VietQR generation flow](docs/assets/vietqr-flow.svg)

[Tiếng Việt](README.md) · [Bank routing snapshot](data/README.md) · [Security](SECURITY.md)

Generate Vietnamese NAPAS 247 bank-transfer QR codes on your own PHP server, **without an API request or API key**. Offline payloads, CRC16 validation, static/dynamic account and card transfers, and lossless PNG/SVG/Data URI images. Framework-independent.

This is a community-maintained, independent implementation, not an official NAPAS or VietQR.io SDK or a payment processor. A valid QR does not verify an account, recipient identity or completed payment. Check the receiving account, amount and memo in the banking app before approving any transfer.

[VietQR.io's update notice](https://www.vietqr.io/thong-bao-cap-nhat) retires its `POST /v2/generate` endpoint on 1 January 2027, not the VietQR standard.

## Installation

PHP 7.4+ (use a currently security-supported PHP in production), Composer 2, iconv, JSON and zlib. No GD, Imagick, cURL or mbstring required at runtime.

Before the package is published to Packagist, install from GitHub:

```bash
composer config repositories.hao159-vietqr vcs https://github.com/hao159/vietqr-php.git
composer require hao159/vietqr-php:dev-main
```

After Packagist publication, `composer require hao159/vietqr-php` is sufficient. The package is not assumed already published.

## Quick start

```php
require 'vendor/autoload.php';

use Hao159\VietQR\VietQR;

$qr = VietQR::create('VCB', '001234567890', 150000, 'Payment HD123');
echo '<img src="' . $qr->dataUrl() . '" alt="Bank transfer QR">';

$qr->payload(); // EMV TLV + checksum
$qr->png();     // raw PNG bytes
$qr->svg();     // raw SVG
$qr->base64('png');
$qr->dataUrl('svg');

$static = VietQR::create('MB', '001234567890'); // payer enters amount
$info = VietQR::parse($qr->payload());
```

Output includes a four-module quiet zone. Integer scale 2–16 (default 8) is pixels per module and preserves square edges. Bank info and sample identifiers are for demonstration; do not transfer funds to them.

## Retired API migration

```php
$result = VietQR::generateQR([
    'accountNo'   => '001234567890',
    'acqId'       => '970436',
    'accountName' => 'NGUYEN VAN A',
    'amount'      => '150000',
    'addInfo'     => 'HD123',
    'template'    => 'compact',
]);
if ($result['code'] === '00') {
    echo $result['data']['qrDataURL'];
}
```

Compatible request keys and success envelope (`code`, `desc`, `data.acqId`, `accountName`, `qrCode`, `qrDataURL`); `acpId` is an additional numeric alias for a spelling in the old API documentation. Name is optional, merely supplied text echoed after normalization, not account verification or part of the IBFT payload.

Migration supports 6–19-digit account **strings**, six-digit bank BIN, whole-VND positive integer/digit string up to 13 digits (null/zero omit amount) and alphanumeric/space memo up to 25 characters after Vietnamese ASCII normalization. The four standard legacy template names are accepted but **render plain QR only**, not the previous branded images, dimensions or custom templates. `media: 'svg'` is available; default PNG; `format: 'text'` returns both legacy response fields. JPEG, financial status codes, bank lookup and account ownership checks are out of scope. Validation errors use documented-style codes 01, 11, 12 and 21–25, and unknown request fields are rejected.

Use the PHP function in-process instead of shipping bank/account data across networks. A [local-only HTTP migration example](examples/http/index.php) is included for callers that must keep an HTTP contract.

## Advanced use

```php
$qr = VietQR::create('ACB', 'VA00123456', '200000', 'Invoice HD123', [
    'billNumber' => 'HD123',
    'reference' => 'ORDER123',
    'customerLabel' => 'CUSTOMER01',
    'mode' => 'dynamic',
]);

$card = VietQR::card('970403', '9704031101234567', 20000, 'CARD');
$bank = VietQR::banks()->find('Vietcombank');
$bin = VietQR::banks()->resolve('VCB');
```

The direct API accepts bank alias/explicit verified six-digit BIN and 1–19 ASCII account-identifier characters (letters, digits, dot, underscore or hyphen; first character alphanumeric). Identifiers must be strings. Card number 12–19 digits must begin with the chosen bank BIN; If a bank's QR route differs from the issued card BIN, use the verified card BIN explicitly. Do not supply CVV/PIN/expiry. Dynamic is merely an initiation marker, not an enforced expiration or one-time-payment system. Defaults to dynamic for a nonzero amount, static otherwise. Amount is an integer or decimal digit string, never floating point. Leading zeros in amounts normalize, while account strings retain them. Memo plus optional `billNumber`, `mobileNumber`, `reference`, `customerLabel` use 25 ASCII bytes each after deterministic Vietnamese accent removal; nested tag 62 is at most 99 bytes. Unsupported Unicode and oversized values are rejected, not truncated.

`parse` gives `bankBin`, `recipient`, `accountNo` or `cardNumber` (other null), `serviceCode`, `dynamic`, `amount` as a string/null, `currency`, `country`, `addInfo`, `billNumber`, `reference`, `additionalData`, `merchantName`, `crc`, and raw `fields`. It parses decoded strings, not image files. `QrCode::fromPayload($payload)` validates before rendering.

`VietQR::verifyCrc` checks the checksum only, not structure/authenticity. `VietQR::isValid` additionally enforces our supported ASCII/VND IBFT profile. It rejects duplicate tags, incorrect lengths, omitted CRC, other currencies, alternate payment networks, transaction fees and unsupported extensions rather than interpreting an ambiguous transfer. This is a scoped IBFT parser, not a universal EMVCo decoder. Optional metadata is unverified. Direct methods throw `ValidationException` (`field()` indicates the invalid field without exposing sensitive raw input).

The bundled offline snapshot contains 77 distinct routing identifiers and aliases. The directory is not a promise of current bank reachability; [provenance and overrides](data/README.md).

## Tests

```bash
composer install
composer validate --strict
composer lint
composer test
composer test:images
# dev/CI-only independent decoder:
sudo apt-get install zbar-tools librsvg2-bin
python3 tools/verify_images.py
composer audit --locked
```

CI tests PHP 7.4–8.5 and minimum/preferred dependency resolutions, golden fixtures, valid/invalid TLV and CRC cases, plus independent PNG/SVG decoding using ZBar. QR matrices come from [BaconQrCode](https://github.com/Bacon/BaconQrCode) (BSD-2-Clause); images use integer module scaling and direct lossless rendering.

References: [old API](https://www.vietqr.io/generate), [NAPAS QR Switching technical specification v1.5.2 (2022, publicly archived by a third party)](https://kiemtrabank.com/documents/QR_Format_T%26C_v1.5.2_EN_102022.pdf), and [EMVCo QR specification](https://www.emvco.com/emv-technologies/qr-codes/). The archived 6.3.1 static-account example contains a length-field inconsistency; tests intentionally reject the malformed sample and include a corrected independently recomputed CRC.

## License

[MIT](LICENSE) for project code. Names/trademarks of NAPAS, VietQR and banks identify compatibility only. No bundled logos or claim of certification, affiliation or endorsement.
