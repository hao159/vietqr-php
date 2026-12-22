# VietQR PHP

[![PHP CI](https://github.com/hao159/vietqr-php/actions/workflows/ci.yml/badge.svg)](https://github.com/hao159/vietqr-php/actions/workflows/ci.yml)

![Luồng tạo VietQR offline](docs/assets/vietqr-flow.svg)

[English](README.en.md) · [Dữ liệu ngân hàng](data/README.md) · [Bảo mật](SECURITY.md)

Thư viện **tạo mã QR chuyển khoản VietQR/NAPAS 247 ngay trong PHP**, không gọi API, không cần API Key, không cần GD, không phụ thuộc Laravel. Đọc payload, kiểm tra CRC16 và xuất PNG, SVG hoặc Data URI.

> **Bản triển khai cộng đồng độc lập.** Không phải SDK chính thức của NAPAS, ngân hàng hoặc Casso. Tạo mã QR không xác nhận chủ tài khoản, số dư hay giao dịch thành công. Luôn đối chiếu thông tin người nhận trên ứng dụng ngân hàng trước chuyển khoản.

Ngày 01/01/2027, [VietQR.io ngừng endpoint `POST /v2/generate`](https://www.vietqr.io/thong-bao-cap-nhat). Chuẩn VietQR và các dịch vụ khác không vì thế ngừng hoạt động. Package này giúp các dự án PHP chuyển việc tạo QR về máy chủ của mình.

## Cài đặt

Yêu cầu PHP 7.4 trở lên (khuyến nghị PHP còn được hỗ trợ bảo mật), Composer 2, extension iconv, JSON, zlib. Không cần Imagick, GD, mbstring hoặc cURL khi chạy thư viện.

Trước khi phát hành trên Packagist, cài bản GitHub:

```bash
composer config repositories.hao159-vietqr vcs https://github.com/hao159/vietqr-php.git
composer require hao159/vietqr-php:dev-main
```

Sau khi có bản phát hành Packagist, chỉ cần `composer require hao159/vietqr-php`. Tên package này chưa đồng nghĩa đã được đăng ký trên Packagist.

## Tạo QR trong một dòng

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Hao159\VietQR\VietQR;

$qr = VietQR::create('VCB', '001234567890', 150000, 'Thanh toán đơn hàng');
echo '<img src="' . $qr->dataUrl() . '" alt="Mã QR chuyển khoản">';
```

Đổi mã ngân hàng (VCB, MB, TCB, ACB...) hoặc BIN 6 số, số tài khoản, số tiền và nội dung. Các số tài khoản trong tài liệu chỉ là dữ liệu minh họa thông số; **không thực hiện giao dịch thử tới chúng**.

```php
echo $qr->payload();                      // Chuỗi QR (EMV TLV + CRC)
echo $qr->svg();                          // SVG
echo $qr->dataUrl('svg');                 // Data URI SVG
echo $qr->base64();                       // PNG Base64 không có tiền tố data:
file_put_contents('qr.png', $qr->png());   // Dữ liệu ảnh PNG nguyên bản

// QR không có số tiền: người chuyển tự nhập.
$static = VietQR::create('MB', '000123456789');

// Hoặc đưa $static->dataUrl() cho thẻ img.
```

Nếu chỉ trả ảnh từ một HTTP route, không echo thêm chuỗi khác trước header:

```php
header('Content-Type: image/png');
header('Cache-Control: no-store');
echo $qr->png();
```

Ảnh mặc định là QR vuông trắng/đen, có vùng trống 4 module, độ phân giải nguyên pixel. Truyền số nguyên 2–16 vào `png($scale)`, `svg($scale)` hoặc `dataUrl('png', $scale)` để đổi pixel/module. Kích thước ảnh phụ thuộc độ dài payload. Mặc định không có logo hay viền; tùy chọn trang trí ở dưới.

### Ảnh QR thật được tạo bởi thư viện

![QR VietQR mẫu được tạo trực tiếp từ PHP](docs/assets/vietqr-demo.png)

- Ngân hàng: Vietcombank (970436)
- Số tài khoản minh họa: `000000000000000`
- Số tiền: 150.000 VND
- Nội dung: `DEMO HD123`

Ảnh PNG thật 392 × 392 px, được tạo bằng `VietQR::create()` và giải mã độc lập thành đúng nội dung. [Xem ảnh SVG](docs/assets/vietqr-demo.svg). Tài khoản toàn số 0 là dữ liệu giả, **không chuyển tiền**. Để tự sinh lại hai định dạng:

```bash
php examples/render-sample.php
# build/demo/vietqr-demo.png và build/demo/vietqr-demo.svg
```

## Gắn logo ở giữa và thêm viền

![QR mẫu có logo và viền tùy chỉnh, sinh trực tiếp từ PHP](docs/assets/vietqr-styled-demo.png)

Ảnh trên được sinh và quét kiểm tra từ cùng payload thử nghiệm (tài khoản toàn số 0, **không chuyển tiền**). [Bản SVG](docs/assets/vietqr-styled-demo.svg).

```php
$qr = VietQR::create('VCB', '000000000000000', 150000, 'DEMO HD123');

$styled = $qr
    ->withLogo(file_get_contents(__DIR__ . '/logo.png'))  // bytes PNG cục bộ
    ->withBorder('#145C58', 2);                           // màu, độ dày theo module

echo '<img src="' . $styled->dataUrl() . '" alt="QR có logo và viền">';
file_put_contents('qr-logo.png', $styled->png());
file_put_contents('qr-logo.svg', $styled->svg());

// Có thể dùng riêng logo hoặc viền, và đặt kích thước logo nhỏ hơn:
$logoOnly = $qr->withLogo(file_get_contents(__DIR__ . '/logo.png'), 12);
$borderOnly = $qr->withBorder('#C15539', 3);
```

- Vẫn không cần extension GD/Imagick hay API. `withLogo($pngBytes, $percent = 18)` nhận **dữ liệu ảnh PNG**, không nhận URL, tên file, SVG/JPEG. PNG không interlace, mỗi kênh 8 bit trở xuống, hỗ trợ RGB/RGBA, indexed, grayscale và transparency; tối đa 1.024 × 1.024 px, 2 MiB. Chỉ dùng đường dẫn tin cậy khi tự đọc file; thư viện không tải file từ mạng. Metadata và profile màu bị loại bỏ, logo giữ tỷ lệ và nền trong suốt được ghép trên nền trắng.
- `$percent`: số nguyên 8–18% chiều rộng ma trận QR, **bao gồm đệm trắng một module** quanh logo. QR có logo tự dùng ECC H và chọn phiên bản QR đủ lớn để không đè các mẫu định vị/căn chỉnh; ma trận càng dày thì nên tăng kích thước ảnh hoặc giữ ảnh gốc khi in. Ví dụ ảnh trên 680 × 680 px ở scale 8.
- `withBorder($color = '#145C58', $width = 2)`: màu HEX 6 chữ số, độ dày 1–8 module, viền luôn nằm **bên ngoài vùng trắng 4 module**. Không thay đổi màu các module đen/trắng.
- Hai phương thức trả về QR mới; `$qr` cũ giữ nguyên. Không thay đổi số tài khoản, số tiền, payload, CRC. Tương thích cả `png()`, `svg()`, `base64()`, `dataUrl()`. API legacy vẫn xuất QR trơn, không đọc logo từ body HTTP.
- Logo làm giảm mức dư sửa lỗi và khả năng quét còn phụ thuộc app, camera, kích thước in/hiển thị. Luôn kiểm thử với app ngân hàng/thiết bị đích; nếu khó quét hãy giảm logo, tăng kích thước ảnh hoặc dùng QR trơn.

Tự tạo lại ảnh mẫu (logo VQ minh họa nguyên bản đi kèm):

```bash
php examples/render-styled-sample.php
# build/demo/vietqr-styled-demo.png và build/demo/vietqr-styled-demo.svg
```

## Hiển thị thông tin dưới QR (tùy chọn)

![Thẻ QR có thông tin chuyển khoản, sinh trực tiếp từ PHP](docs/assets/vietqr-details-demo.png)

[Ảnh SVG](docs/assets/vietqr-details-demo.svg). Mã mẫu dùng số tài khoản giả toàn số 0; không chuyển tiền.

```php
$qr = VietQR::create('VCB', '000000000000000', 123123, 'DEMO HD123')
    ->withDetails('NGUYỄN VĂN A');
echo $qr->dataUrl();
```

Mặc định khi gọi `withDetails()`, hiển thị các trường có sẵn: tên ngân hàng, số tài khoản/thẻ, số tiền, nội dung và tên chủ tài khoản (nếu truyền). Mỗi trường có thể tắt riêng:

```php
$qr = VietQR::create('VCB', '000000000000000', 123123, 'DEMO HD123')
    ->withDetails('NGUYỄN VĂN A', [
        'bankName' => true,
        'accountName' => true,
        'accountNo' => true,
        'amount' => true,
        'addInfo' => false,
        // 'bankLogo' => file_get_contents('logo-ngan-hang.png'), // tùy chọn, PNG bạn có quyền dùng
    ]);
```

Kết hợp với `withLogo()` và `withBorder()` nếu cần. Không gọi `withDetails()` thì ảnh QR mặc định giữ nguyên; các giá trị bị thiếu tự ẩn. Tên chủ tài khoản chỉ là chữ người dùng cung cấp (tiếng Việt/ASCII, tối đa 100 ký tự), không được ngân hàng xác thực và không đổi payload. Logo ngân hàng dưới QR nhận bytes PNG hợp lệ từ caller, không tải URL tự động. Mã QR và vùng trắng 4 module được giữ nguyên; phần thông tin nối phía dưới, kích thước ảnh có thể tăng. Tên ngân hàng tra từ danh mục local. PNG và SVG (QR vector, phần chữ raster ổn định) không cần GD, Imagick, font hệ thống hay mạng. Font hiển thị có [giấy phép riêng](data/fonts/LICENSE-DejaVu.txt).


Tên ngân hàng đầy đủ và tham chiếu logo có ngay trong danh mục offline (78 thương hiệu/tổ chức, 77 BIN duy nhất):

```php
$banks = VietQR::banks();
echo $banks->fullName('VCB');
echo $banks->logoUrl('VCB'); // PNG ngang, URL nguồn hoặc null
echo $banks->logoUrl('VCB', 'circle', 'svg'); // logo tròn nếu có
```

Thư viện không đóng gói artwork logo bên thứ ba, không tự tải URL. Nếu nhúng logo vào QR, tải bản được phép sử dụng trước rồi truyền PNG bytes vào `withLogo()` hoặc `withDetails(..., ['bankLogo' => $bytes])`. Xem [danh mục và nguồn](data/README.md).

Tự tạo ảnh minh họa: `php examples/render-details-sample.php`.


## Chuyển từ API cũ

Trước đây phải gọi POST với JSON body, giờ có thể truyền nguyên mảng PHP vào `VietQR::generateQR()`:

```php
$response = VietQR::generateQR([
    'accountNo'   => '001234567890',
    'accountName' => 'NGUYEN VAN A', // tên hiển thị do bạn cung cấp, chưa xác minh
    'acqId'       => '970436',
    'amount'      => '150000',
    'addInfo'     => 'HD123',
    'template'    => 'compact',
]);

if ($response['code'] === '00') {
    echo '<img src="' . $response['data']['qrDataURL'] . '" alt="QR">';
}
```

Giữ cấu trúc thành công `code`, `desc`, `data.acqId`, `data.accountName`, `data.qrCode`, `data.qrDataURL`. Có thêm `data.acpId` kiểu số nguyên để tương thích ví dụ cũ viết nhầm tên trường.

**Giới hạn tương thích có chủ đích:**
- `accountNo` bắt buộc chuỗi 6–19 chữ số. `acqId` là BIN 6 số (chuỗi hoặc số nguyên), không phải alias.
- `accountName` là chuỗi tùy chọn 5–50 ký tự sau khi bỏ dấu, viết hoa; để trống nếu không biết. Tên chỉ phản hồi lại, không được tra cứu và không đưa vào payload chuyển khoản.
- `amount` nguyên VND dương tối đa 13 chữ số; hoặc bỏ qua/`null`/`0` để người quét nhập tiền. Không nhận float, phân cách hàng nghìn hoặc số âm.
- `addInfo` tối đa 25 ký tự ASCII sau khi bỏ dấu tiếng Việt, chữ/số/khoảng trắng. Không lặng lẽ cắt nội dung hóa đơn.
- `template` nhận bốn giá trị `qr_only`, `compact`, `compact2`, `print` để giảm công sửa code, nhưng **đều xuất QR trơn**; không sao chép logo, template có thương hiệu, kích thước ảnh cũ hoặc template tùy chỉnh. `media: 'svg'` hoặc `format: 'svg'` để xuất SVG; mặc định PNG. `format: 'text'` vẫn trả cả payload và ảnh theo cấu trúc migration. Không hỗ trợ JPEG trong bản này.
- Lỗi kiểm tra dữ liệu trả mã dạng chuỗi `01`/`11`/`12`/`21`…`25`; không giả lập dịch vụ tra cứu tài khoản, hạn mức, xác minh tên hoặc lỗi mạng. Trường lạ bị từ chối thay vì bỏ qua nhầm số tiền.

Đây là thay thế **logic sinh QR**, không phải proxy HTTP hoàn chỉnh. Xem [route HTTP mẫu tự host cục bộ](examples/http/index.php) nếu code cũ không thể gọi PHP trực tiếp.

## Số tiền, nội dung và lựa chọn nâng cao

```php
$qr = VietQR::create('ACB', 'VA001234567', '200000', 'HD123', [
    'billNumber'    => 'HD123',
    'reference'     => 'ORDER123',
    'customerLabel' => 'KH001',
    'mode'          => 'dynamic', // mặc định: có số tiền thì dynamic, không có thì static
]);

$card = VietQR::card('970403', '9704031101234567', 10000, 'TEST');
```

API mới nhận identifier tài khoản 1–19 ký tự ASCII dạng chữ/số, dấu chấm, gạch nối hoặc gạch dưới (hữu ích cho một số tài khoản định danh). Tài khoản phải truyền bằng chuỗi để giữ số 0 đầu; không chuyển sang int. Chuyển đến thẻ dùng số thẻ nhận tiền 12–19 chữ số, đầu số phải trùng BIN đã chọn. Với thẻ, nếu ngân hàng dùng mã định tuyến QR khác BIN thẻ thì truyền BIN thực đã xác minh. Không sử dụng PIN/CVV/ngày hết hạn.

Nội dung, bill number, reference, customer label, mobile number dài tối đa 25 byte ASCII mỗi trường sau chuẩn hóa tiếng Việt. Tổng TLV trong tag 62 không quá 99 byte. Tính chính xác nội dung và số tiền quan trọng hơn việc cố sửa dữ liệu sai. Project không hỗ trợ QR merchant QRPUSH, QRCASH ATM hoặc foreign currency. Dynamic chỉ là cờ payload, không tự hủy QR sau khi chuyển.

## Đọc và kiểm tra QR

```php
$info = VietQR::parse($qr->payload());

echo $info['bankBin'];           // '970416'
echo $info['accountNo'];         // 'VA001234567'
echo $info['amount'];            // '200000'; kiểu string, null nếu không đặt tiền
echo $info['addInfo'];           // 'HD123'
echo $info['billNumber'];        // 'HD123'
var_dump($info['dynamic']);      // true
var_dump(VietQR::isValid($qr->payload()));
var_dump(VietQR::verifyCrc($qr->payload()));
```

Hoặc tạo ảnh từ một payload đã được kiểm tra bằng `QrCode::fromPayload($text)`. Parser nhận **chuỗi quét giải mã** (không tự đọc ảnh QR), đọc nested tag 38/01 và tag 62, kiểm CRC16/CCITT-FALSE; phát hiện length sai, tag trùng, CRC không cuối, currency khác VND và thông tin thanh toán không được hỗ trợ. Không bỏ qua phí/địa chỉ thanh toán khác khiến nội dung chuyển tiền mơ hồ. QR IBFT hợp lệ ngoài phạm vi ASCII VND hoặc có extension lạ có thể bị từ chối.

`verifyCrc()` chỉ xác minh checksum, không xác minh cấu trúc/tính xác thực. `isValid()` kiểm thêm profile IBFT hỗ trợ. API mới ném `Hao159\VietQR\ValidationException` khi input sai; `field()` trả tên trường lỗi, không nhúng dữ liệu tài khoản vào thông báo.

## Tra cứu ngân hàng offline

```php
$bank = VietQR::banks()->find('VCB'); // ['bin'=>'970436', 'code'=>'VCB', ...]
$all = VietQR::banks()->all();
$bin = VietQR::banks()->resolve('Vietcombank');
```

Có 77 BIN/định danh định tuyến và alias phổ biến, không tải mạng khi chạy. Danh sách này chỉ phục vụ tra cứu tên/mã; không xác nhận hỗ trợ thanh toán hiện tại. Truyền BIN 6 số đã được xác minh trực tiếp nếu chưa có trong danh mục. [Nguồn dữ liệu và cách cập nhật](data/README.md).

## Kiểm thử và phát triển

```bash
composer install
composer validate --strict
composer lint
composer test
composer test:images
# Linux/CI: chỉ dùng cho kiểm thử độc lập
sudo apt-get install zbar-tools librsvg2-bin
python3 tools/verify_images.py
composer audit --locked
```

CI kiểm thử PHP 7.4–8.5 với phiên bản dependency thấp và mới, fixture công khai Casso và mẫu đặc tả NAPAS, phân tích TLV, ảnh được quét bằng decoder ZBar độc lập. Chỉ một thư viện Composer để mã hóa ma trận QR: [BaconQrCode](https://github.com/Bacon/BaconQrCode), giấy phép BSD-2-Clause. Render PNG/SVG xuất từ ma trận; không tự viết lại thuật toán mã hóa QR. Không có kết nối mạng khi tạo mã.

## Tài liệu tham chiếu

- [VietQR.io – thông báo ngừng API](https://www.vietqr.io/thong-bao-cap-nhat)
- [VietQR.io – đặc tả API cũ & ví dụ](https://www.vietqr.io/generate)
- [NAPAS QR Switching, v1.5.2, bản tài liệu công khai lưu trữ bên thứ ba (2022)](https://kiemtrabank.com/documents/QR_Format_T%26C_v1.5.2_EN_102022.pdf)
- [EMVCo QR Code Specification, Merchant-Presented](https://www.emvco.com/emv-technologies/qr-codes/)

## Giấy phép

[MIT](LICENSE) cho mã nguồn dự án. VietQR, NAPAS, tên/logo ngân hàng thuộc chủ sở hữu tương ứng, được nhắc đến với mục đích mô tả khả năng tương thích; không có logo ngân hàng/thương mại đóng gói; logo VQ trong ví dụ là minh họa nguyên bản. Không tuyên bố chứng nhận NAPAS/EMVCo.
