<?php

declare(strict_types=1);

namespace Hao159\VietQR;

use Hao159\VietQR\Internal\Fields;
use Hao159\VietQR\Internal\Tlv;
use Hao159\VietQR\Internal\TransferPayload;

/** Framework-neutral public facade. */
final class VietQR
{
    /** $accountNo MUST be a string, including any leading zeroes. */
    public static function create($bank, $accountNo, $amount = null, $addInfo = '', array $options = []): QrCode
    {
        $bin = BankDirectory::standard()->resolve($bank);

        return QrCode::fromPayload(TransferPayload::build($bin, $accountNo, Fields::ACCOUNT, $amount, $addInfo, $options));
    }

    public static function card($bank, $cardNumber, $amount = null, $addInfo = '', array $options = []): QrCode
    {
        $bin = BankDirectory::standard()->resolve($bank);

        return QrCode::fromPayload(TransferPayload::build($bin, $cardNumber, Fields::CARD, $amount, $addInfo, $options));
    }

    public static function parse($payload): array
    {
        return TransferPayload::parse($payload);
    }

    public static function isValid($payload): bool
    {
        try {
            self::parse($payload);

            return true;
        } catch (ValidationException $e) {
            return false;
        }
    }

    public static function verifyCrc($payload): bool
    {
        return is_string($payload) && strlen($payload) <= 1024 && Tlv::verifyChecksum($payload);
    }

    public static function banks(): BankDirectory
    {
        return BankDirectory::standard();
    }

    /** Migration adapter for the discontinued VietQR.io POST /v2/generate. */
    public static function generateQR(array $body): array
    {
        return LegacyApi::generate($body);
    }
}
