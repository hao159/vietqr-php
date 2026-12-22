# Verification report — 2026-12-22 (VN)

The source was tested against real PHP executables in an isolated development workspace (Debian Linux x86_64). These are not bank acceptance tests or a formal payment-system certification.

| Runtime | Composer resolution | Payload/parser/validation checks | Independent image scans | Result |
|---|---|---:|---:|---|
| PHP 7.4.33 | BaconQrCode 2.0.8, dasprid/enum 1.0.7 | 982 | 30 | PASS |
| PHP 8.4.28 | BaconQrCode 3.1.1, dasprid/enum 1.0.7 | 982 | 30 | PASS |

- Both runs also passed all 982 checks with PHP URL streams disabled (`allow_url_fopen=0`); no PHP cURL extension in these local tests.
- All 15 PHP source/test/example files linted on both interpreters.
- `composer validate --strict` passed. Each image suite rendered 5 payloads at 3 independent module sizes, both PNG and SVG. ZBar 0.23.93 scanned all 60 images in total, including SVG rasterized by librsvg 2.60.0, requiring the exact input payload. Python `binascii.crc_hqx` cross-checked 15 encoded CRCs per runtime. PNG chunk CRCs, dimensions, grayscale pixels and four-module quiet zones checked too.
- Local actual PHP built-in HTTP server accepted eight test requests: compatible success response, input errors, invalid JSON, non-object JSON, body size limit, media type and unknown route.
- Installed the package into a clean Composer consumer project through a local path repository (not Packagist) and called the documented facade through that consumer's vendor autoloader successfully.
- Composer dependency resolution completed on both versions. Packagist's public security-advisory endpoint returned empty advisory lists for `bacon/bacon-qr-code` and `dasprid/enum` at the time checked. The first `composer audit --locked` attempt on PHP 8.4 could not access the advisory endpoint through the proxy, not a reported vulnerability; CI includes an audit.
- Public golden vector from the former VietQR.io API matched byte-for-byte; NAPAS published dynamic-account and static-card vectors matched. The circulated NAPAS v1.5.2 section 6.3.1 static-account sample appears to specify 12 characters for a 13-character account; strict TLV validation correctly rejects this inconsistent sample. A corrected fixture is checked against independent CRC calculation.

## Not verified

The remote GitHub Actions matrix (PHP 7.4–8.5, latest and minimum dependency variants) is configured in `.github/workflows/ci.yml`; only the two real local runtimes above are claimed as executed. No physical banking-app scanning or actual transfer, recipient ownership/lookup, bank certification, Packagist publication, or guaranteed current reachability of directory entries was tested.
