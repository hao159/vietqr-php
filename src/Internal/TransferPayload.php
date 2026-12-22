<?php

declare(strict_types=1);

namespace Hao159\VietQR\Internal;

use Hao159\VietQR\ValidationException;

/** @internal NAPAS 247 (QR IBFT), VND only. */
final class TransferPayload
{
    public static function build(string $bin, $recipient, string $service, $amount, $memo, array $options): string
    {
        $bin = Fields::bin($bin);
        if ($service === Fields::ACCOUNT) {
            $recipient = Fields::account($recipient);
        } elseif ($service === Fields::CARD) {
            $recipient = Fields::card($recipient, $bin);
        } else {
            throw new ValidationException('service', 'Unsupported service.');
        }
        $amount = Fields::amount($amount);
        $allowed = ['mode', 'billNumber', 'mobileNumber', 'reference', 'customerLabel'];
        foreach ($options as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                throw new ValidationException('options', 'Unknown generation option.');
            }
        }
        $mode = array_key_exists('mode', $options) ? $options['mode'] : ($amount === null ? 'static' : 'dynamic');
        if ($mode !== 'static' && $mode !== 'dynamic') {
            throw new ValidationException('mode', 'Choose static or dynamic.');
        }

        $merchant = Tlv::encode('00', Fields::GUID)
            . Tlv::encode('01', Tlv::encode('00', $bin) . Tlv::encode('01', $recipient))
            . Tlv::encode('02', $service);
        $payload = Tlv::encode('00', '01')
            . Tlv::encode('01', $mode === 'dynamic' ? '12' : '11')
            . Tlv::encode('38', $merchant)
            . Tlv::encode('53', '704');
        if ($amount !== null) {
            $payload .= Tlv::encode('54', $amount);
        }
        $payload .= Tlv::encode('58', 'VN');

        $additional = '';
        foreach (['billNumber' => '01', 'mobileNumber' => '02', 'reference' => '05', 'customerLabel' => '06'] as $field => $tag) {
            if (array_key_exists($field, $options)) {
                $additional .= Tlv::encode($tag, self::label($options[$field], $field));
            }
        }
        if ($memo !== null && $memo !== '') {
            $additional .= Tlv::encode('08', self::label($memo, 'addInfo'));
        }
        if ($additional !== '') {
            if (strlen($additional) > 99) {
                throw new ValidationException('additionalData', 'Nested tag 62 exceeds 99 bytes; shorten or remove fields.');
            }
            $payload .= Tlv::encode('62', $additional);
        }

        return Tlv::appendChecksum($payload);
    }

    /**
     * Strict parser for this library's ASCII IBFT/VND profile. Unsupported
     * payment accounts, convenience fees and extensions are rejected, never ignored.
     */
    public static function parse($payload): array
    {
        if (!is_string($payload) || strlen($payload) > 1024 || !preg_match('/\A[\x20-\x7E]+\z/D', $payload)) {
            throw new ValidationException('payload', 'Expected an ASCII VietQR IBFT payload (up to 1024 bytes).');
        }
        if (!Tlv::verifyChecksum($payload)) {
            throw new ValidationException('payload', 'Invalid or missing CRC16.');
        }
        $root = Tlv::decode($payload);
        if (array_key_first($root) !== '00' || array_key_last($root) !== 63
            || ($root['00'] ?? null) !== '01' || !in_array($root['01'] ?? null, ['11', '12'], true)
            || ($root[53] ?? null) !== '704' || ($root[58] ?? null) !== 'VN'
            || !isset($root[38], $root[63])) {
            throw new ValidationException('payload', 'Unsupported or incomplete VietQR profile.');
        }
        self::only($root, ['00', '01', '38', '52', '53', '54', '58', '59', '60', '61', '62', '63']);

        // CRC is always last; its TLV must be four hexadecimal characters.
        if (!preg_match('/\A[0-9A-F]{4}\z/D', $root[63])) {
            throw new ValidationException('payload', 'Invalid checksum field.');
        }
        $merchant = Tlv::decode($root[38]);
        self::only($merchant, ['00', '01', '02']);
        if (($merchant['00'] ?? null) !== Fields::GUID || !isset($merchant['01'], $merchant['02'])) {
            throw new ValidationException('payload', 'Missing or unsupported NAPAS routing data.');
        }
        $beneficiary = Tlv::decode($merchant['01']);
        self::only($beneficiary, ['00', '01']);
        if (!isset($beneficiary['00'], $beneficiary['01'])) {
            throw new ValidationException('payload', 'Missing recipient routing data.');
        }

        $bin = Fields::bin($beneficiary['00']);
        $service = $merchant['02'];
        if ($service === Fields::ACCOUNT) {
            $recipient = Fields::account($beneficiary['01']);
        } elseif ($service === Fields::CARD) {
            $recipient = Fields::card($beneficiary['01'], $bin);
        } else {
            throw new ValidationException('payload', 'Only QRIBFTTA and QRIBFTTC are supported.');
        }

        $amount = isset($root[54]) ? Fields::receivedAmount($root[54]) : null;
        $additional = isset($root[62]) ? Tlv::decode($root[62]) : [];
        self::only($additional, ['01', '02', '03', '04', '05', '06', '07', '08', '09']);
        foreach ($additional as $tag => $value) {
            if ($tag === '09') {
                if (!preg_match('/\A[AME]{1,3}\z/D', $value) || count(array_unique(str_split($value))) !== strlen($value)) {
                    throw new ValidationException('payload', 'Invalid additional consumer data request.');
                }
            } else {
                Text::received($value, 25);
            }
        }
        if (isset($root[52]) && !preg_match('/\A[0-9]{4}\z/D', $root[52])) {
            throw new ValidationException('payload', 'Invalid category code.');
        }
        foreach ([59 => 25, 60 => 15, 61 => 10] as $tag => $max) {
            if (isset($root[$tag])) {
                Text::received($root[$tag], $max);
            }
        }

        return [
            'bankBin' => $bin,
            'recipient' => $recipient,
            'accountNo' => $service === Fields::ACCOUNT ? $recipient : null,
            'cardNumber' => $service === Fields::CARD ? $recipient : null,
            'serviceCode' => $service,
            'dynamic' => $root['01'] === '12',
            'amount' => $amount,
            'currency' => 'VND',
            'country' => 'VN',
            'addInfo' => $additional['08'] ?? '',
            'billNumber' => $additional['01'] ?? null,
            'reference' => $additional['05'] ?? null,
            'additionalData' => $additional,
            // Optional tag 59 is unverified supplied text, not an account lookup.
            'merchantName' => $root[59] ?? null,
            'crc' => $root[63],
            'fields' => $root,
        ];
    }

    private static function label($value, string $field): string
    {
        $text = Text::ascii($value, $field, 25);
        if ($text === '***') {
            // EMVCo reserves this value to ask the payer for input. A caller
            // intending an exact reference should never emit that accidentally.
            throw new ValidationException($field, 'Reserved consumer-input marker (***).');
        }

        return $text;
    }

    private static function only(array $fields, array $allowed): void
    {
        foreach ($fields as $tag => $value) {
            if (!in_array((string) $tag, $allowed, true)) {
                throw new ValidationException('payload', 'Unsupported TLV field; refusing ambiguous transfer.');
            }
        }
    }
}
