# Security and payment integrity

This package generates and parses offline transfer QR payloads. It **never submits, verifies or confirms a payment**, validates recipient identity through a bank, or connects to a transaction API. The CRC16 is only an accidental-corruption check, not a signature or authentication.

- Treat scanned QR strings and bank alias data as untrusted input. Verify account/BIN, amount and payment reference against the expected order and against the recipient details shown in the banking app.
- Never let untrusted input override the receiving account or monetary units bound to your merchant's order. Use the server's authoritative amount/recipient. Do not derive an order's status from a QR, even one with a valid CRC.
- Numeric identifiers must remain strings; compare normalized amount strings to your own ledger. Do not use floating point for currency.
- A QR payload and image disclose the receiving account/card identifier and reference (and amount if supplied). Avoid logging full payloads, avoid public URLs/caches with personal data, and never place passwords, PINs or CVVs in a QR.
- This library does not support ambiguous extra networks, convenience/tip fees, arbitrary Unicode or non-VND amounts; it rejects them instead of hiding details.
- Keep PHP (especially legacy PHP 7.4/8.0), Composer and dependencies patched. Compatibility with an old interpreter is not a recommendation to deploy that interpreter.
- Do not assume an offline list is proof that a bank/receiver is active. Verify and review any updated routing data. No automatic directory downloads.
- Logo input accepts bounded raw PNG bytes only, not paths or URLs. The decoder discards metadata and re-encodes pixels, and rejects unsupported/corrupt PNGs, dimensions larger than 1,024 per side, and inputs larger than 2 MiB. Treat uploaded logos as untrusted: enforce request-size/rate limits and never pass untrusted filenames to your own file-reading code. Logos are visual branding, not proof of merchant or bank identity.
- Use authentication, request-size/rate limits and HTTPS for any HTTP service built around this library; the sample endpoint is a loopback development example only.

Report security issues privately using the repository's Security reporting facility if enabled, or ask the repository maintainer for a private contact channel. Do not include real financial identifiers in public issues or logs.
