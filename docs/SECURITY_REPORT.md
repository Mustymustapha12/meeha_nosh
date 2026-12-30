# Security assessment

Single-owner setup requires a private key. Authentication uses password_hash, password_verify, strict sessions, session ID rotation, HttpOnly, SameSite Strict and a 30 minute idle limit. The secure cookie flag depends on detecting HTTPS. The application throttles failed attempts by source address. A CSRF check protects writes. Token uniqueness and a serialized transaction protect against resubmission.

Native PDO parameters bind external data. Dynamic table and column lists come from application code or checked archive metadata. Output is escaped. File handlers accept size-limited JPEG/PNG images, decode and re-encode them to randomly named PNGs outside the document root. Only the configured business logo is available to signed-out users. Encrypted backup uses sodium password derivation and authenticated encryption.

Local browser checks covered unauthenticated export access, missing CSRF and a repeated submission. Composer and npm audits reported no known advisories. These checks do not establish comprehensive security. Verify proxy HTTPS detection, throttling, upload handling, session expiry and concurrent access in staging. Review file permissions and log retention. Keep all secrets and backups outside Git. The backup tool is CLI only and requires trusted archives.
