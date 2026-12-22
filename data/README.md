# Bank routing alias and display metadata snapshot

- Snapshot reviewed 2026-12-22: 77 distinct six-digit QR routing identifiers. A live public GET of [VietQR.io v3 bank directory](https://api.vietqr.io/v3/banks) returned 78 records; `BAOKIM` and `VICASSO` share `971022`. The set of 77 BINs has not changed from the previous bundled snapshot.
- Primary references: [State Bank of Vietnam, letter 1589/NHNN-TT, 05 March 2024 (BINs issued through 31 December 2023)](https://sbv.gov.vn/documents/d/sbv_portal/566440), [VietQR.io bank API documentation](https://www.vietqr.io/api-bank) and [public directory](https://www.vietqr.io/api-bank/demo), consulted 2026-12-22. [NAPAS's service overview](https://napas.com.vn/dich-vu-chuyen-tien-nhanh-napas-247) describes the VietQR network; neither it nor a card-BIN assignment alone establishes a current QR routing identifier.
- Some providers publish a separate QR-routing ID from their issued-card BIN. In the directory `CIMB` and `MAFC` resolve to the QR routing IDs listed by VietQR.io, not the SBV's issued-card numbers. Likewise, the public directory lists Timo with `963388` while [Timo's own guidance](https://timo.vn/en/faqs/) explicitly gives BVBank's fast-transfer code `970454`. Keep both distinct listed routes; do not remap one onto the other. Users should follow the recipient's own instructions. The caller may pass any verified six-digit BIN explicitly; we do **not** infer an unknown recipient's bank from a card prefix or account.
- One BIN can have multiple names. These are aliases on one record, not duplicate entries. `BAOKIM` and `VICASSO` are an example. An explicit `VICASSO` alias has its own display metadata and logo references, but the BIN alone cannot distinguish the wallet branding. Numeric `971022` resolves to canonical Bảo Kim.
- Independently reviewed brand/name updates preserve existing codes and legacy aliases: [Sacombank / Sài Gòn Tài Lộc, 1 June 2026](https://www.sacombank.com.vn/trang-chu/tin-tuc/thong-bao/2026/sacombank-thong-bao-thay-doi-ten-goi.html); [GPBank / Kỷ Nguyên Thịnh Vượng, 2025](https://www.gpbank.com.vn/tin-tuc/thong-cao-bao-chi/2025/gpbank-doi-ten-thanh-ngan-hang-ky-nguyen-thinh-vuong); [VCBNeo, formerly CB](https://vcbneo.com.vn/Pages/About.aspx); [Vikki, formerly DongA Bank](https://vikkibank.vn/thong-bao-v-v-donga-bank-doi-ten-thanh-ngan-hang-so-vikki/); [MBV, formerly OceanBank](https://www.mbv.com.vn/mang-luoi); [BVBank, formerly Viet Capital Bank](https://bvbank.net.vn/tin-tuc/ngan-hang-ban-viet-cong-bo-ten-viet-tat-tieng-anh-moi-bvbank/); [LPBank / Lộc Phát Việt Nam](https://lpbank.com.vn/cham-soc-khach-hang/bai-viet/1602-lpbank-cong-bo-ten-thuong-mai-moi-ngan-hang-loc-phat-viet-nam); [PGBank / Thịnh vượng và Phát triển](https://www.pgbank.com.vn/tin-tuc/pgbank-d-i-ten-goi-huong-toi-nhung-gia-tri-moi-trong-thoi-ky-chuyen-d-i-1216).
- Presence in this directory **does not** imply active transfer support, account validity, or bank certification. Banks may merge, rebrand or change routing. Verify details through your banking app before transferring.

## Display metadata and logos

`bank-metadata.json` contains names for display and documented source URLs (not image files), separated from routing data. It includes 77 canonical entries and one wallet-brand variant. At review time the API supplied horizontal PNG/SVG URLs for all 78 named entries, plus round PNG/SVG URLs for 71; the other 7 return `null`. The names are display information, not a live legal registry. GPBank's outdated full name in the upstream directory was corrected against GPBank's own announcement.

Only factual routing identifiers, organisation names, aliases and asset URLs are included; no logo artwork or account data is copied into this package. The MIT license covers original project code, not third-party trademarks or copyrighted images. VietQR is a NAPAS brand; bank logos remain their owners' intellectual property. Public availability of an asset URL does not extend an unrestricted right to redistribute the image. Use the logos only as permitted by their rights holders. Source URLs may change, and source artwork may lag branding updates.

The following calls are local lookups only. A missing URL returns `null`, never an invented path. A custom `BankDirectory` does not automatically attach the bundled logo metadata.

```php
$banks = \Hao159\VietQR\VietQR::banks();
$bankName = $banks->fullName('VCB');
$logoUrl = $banks->logoUrl('VCB'); // source reference for a horizontal PNG
$roundSvg = $banks->logoUrl('VCB', 'circle', 'svg');
$logos = $banks->logos('VCB'); // both shapes and formats (nullable)
```

For an embedded bank logo, obtain a permitted PNG separately and save it locally. Supply its raw PNG bytes to `withLogo(file_get_contents('/path/to/logo.png'))`. The library does not fetch URLs, execute SVG, send account information to asset publishers or perform any network request. Do not interpolate external input into a file or URL path. Check the resulting code on the intended banking app before use.

## Updating

Review changes from source, preserving established codes unless evidence supports changing them. Update `banks.json` and `bank-metadata.json` together, and run `composer test`. Apps can keep their own reviewed JSON and instantiate `new BankDirectory($entries)`, then pass its `resolve()` result to `VietQR::create()`. Never install unreviewed routing data. No runtime network call or background update is performed.
