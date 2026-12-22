# Local HTTP migration example

Prefer using `VietQR::generateQR(array $body)` inside your PHP application. If legacy integrations must use HTTP, this intentionally small, local-only example shows the same route.

```bash
composer install
php -S 127.0.0.1:8787 examples/http/index.php
curl -X POST http://127.0.0.1:8787/v2/generate \
  -H 'Content-Type: application/json' \
  -d '{"accountNo":"001234567890","acqId":"970436","amount":"150000","addInfo":"HD123"}'
```

No old API key needed for a local call. This is **not** an authenticated public HTTP service; never make the development server Internet-facing. Production applications must provide own authentication, authorization, HTTPS, request/rate limits and private logging. Request fields must be checked against the authoritative order. Use demonstration data only and never submit actual payments against these examples.
