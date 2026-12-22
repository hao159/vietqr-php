# Changelog

## Unreleased

- Offline NAPAS IBFT account/card payload generation and strict scoped parsing, CRC16 validation, static and dynamic initiation markers.
- Vietnamese accent normalization without truncating transfer references; exact integer VND handling and leading-zero-safe identifiers.
- PNG/SVG/Data URI/base64 rendering with four-module quiet zone using BaconQrCode's QR encoder.
- Opt-in immutable center PNG logo and outer border, both PNG/SVG with no GD/Imagick. ECC H, alignment-aware center, strict bounded PNG decoding and preserved quiet zone.
- Optional immutable transfer-details card (PNG/SVG), independent field toggles, Vietnamese text, exact decimal amount, local caller-supplied bank logo; no runtime font/image extension.
- Migration adapter for the retired VietQR.io `/v2/generate` body/response; plain QR only, no branded template or account lookup.
- Reviewed local bank-routing aliases, independent decoder verification, PHP 7.4–8.5 test matrix, bilingual docs and local HTTP sample.
- Refreshed bank aliases and offline full-name/logo URL metadata for 78 brands and 77 distinct routing identifiers; no bank image assets are redistributed.
