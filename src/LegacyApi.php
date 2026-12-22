<?php

declare(strict_types=1);

namespace Hao159\VietQR;

use Hao159\VietQR\Internal\Fields;
use Hao159\VietQR\Internal\Renderer;
use Hao159\VietQR\Internal\Text;

/** Offline migration adapter; output images are plain QR codes, not licensed branded templates. */
final class LegacyApi
{
    public static function generate(array $body): array
    {
        // Do not silently drop misspelled payment fields (e.g. "ammount").
        $allowed = ['accountNo', 'accountName', 'acqId', 'amount', 'addInfo', 'format', 'template', 'media'];
        foreach ($body as $field => $value) {
            if (!in_array($field, $allowed, true)) {
                return self::error('01', 'Tham số không được hỗ trợ');
            }
        }
        $accountMissing = !isset($body['accountNo']) || $body['accountNo'] === '';
        $bankMissing = !isset($body['acqId']) || $body['acqId'] === '';
        if ($accountMissing && $bankMissing) {
            return self::error('01', 'Thiếu tham số');
        }
        if ($accountMissing) {
            return self::error('11', 'Thiếu tham số Mã tài khoản');
        }
        if ($bankMissing) {
            return self::error('12', 'Thiếu tham số Mã ngân hàng');
        }
        if (!is_string($body['accountNo']) || !preg_match('/\A[0-9]{6,19}\z/D', $body['accountNo'])) {
            return self::error('21', 'Mã tài khoản không hợp lệ');
        }
        try {
            $bin = Fields::bin($body['acqId']);
        } catch (ValidationException $e) {
            return self::error('22', 'Mã ngân hàng không hợp lệ');
        }

        try {
            // The documented old request marks the name optional. When provided,
            // validate and echo it; it is not encoded in IBFT or bank-verified.
            $name = isset($body['accountName']) && $body['accountName'] !== ''
                ? strtoupper(Text::ascii($body['accountName'], 'accountName', 50, true, 5)) : '';
        } catch (ValidationException $e) {
            return self::error('23', 'Tên tài khoản không hợp lệ');
        }
        try {
            $amount = Fields::amount($body['amount'] ?? null);
        } catch (ValidationException $e) {
            return self::error('24', 'Số tiền không hợp lệ');
        }
        try {
            $memo = isset($body['addInfo']) && $body['addInfo'] !== ''
                ? Text::ascii($body['addInfo'], 'addInfo', 25, true) : '';
        } catch (ValidationException $e) {
            return self::error('25', 'Nội dung chuyển tiền không hợp lệ');
        }

        // Known legacy templates render a plain QR (like the offline JS SDK).
        // Custom template names cannot be interpreted offline.
        $template = $body['template'] ?? 'qr_only';
        if (!in_array($template, ['qr_only', 'compact', 'compact2', 'print'], true)) {
            return self::error('01', 'Mẫu QR không được hỗ trợ offline');
        }
        $format = $body['format'] ?? 'text';
        if (!in_array($format, ['text', 'png', 'svg'], true)) {
            return self::error('01', 'Định dạng QR không được hỗ trợ offline');
        }
        try {
            $media = Renderer::media($body['media'] ?? ($format === 'svg' ? 'svg' : 'png'));
        } catch (ValidationException $e) {
            return self::error('01', 'Định dạng ảnh không được hỗ trợ offline');
        }

        $qr = VietQR::create($bin, $body['accountNo'], $amount, $memo);

        return [
            'code' => '00',
            'desc' => 'Gen VietQR successful!',
            'data' => [
                'acqId' => $bin,
                // Older API reference contains acpId (a typo); preserve both.
                'acpId' => (int) $bin,
                'accountName' => $name,
                'qrCode' => $qr->payload(),
                'qrDataURL' => $qr->dataUrl($media),
            ],
        ];
    }

    private static function error(string $code, string $message): array
    {
        return ['code' => $code, 'desc' => $message];
    }
}
