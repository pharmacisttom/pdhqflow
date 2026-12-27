# Development email and registration boundary

Only the local and testing environments issue or validate mock OTP challenges. The local API requires a syntactically valid address ending in .test. The browser receives a demonstration code in the response. This simulates a delivery for synthetic scenarios and provides no proof of actual mailbox ownership.

## Flow

- POST `api/v1/auth/email/otp` accepts email and locale. The six-digit code expires after five minutes. The session holds the current challenge ID and recipient. The database stores only the HMAC digest of the challenge and code, expiry, failure count, and verification time. A new challenge removes the previous session authorization.
- POST `api/v1/auth/email/verify` accepts code and optionally a request UUID to recover one request. Verification locks the challenge, rejects reuse and locks after five failures. It rotates the session ID and grants 30 minutes of access subject to request ownership checks.
- POST `api/v1/registrations` stores encrypted email and profile, keyed owner and identity digests, locale, privacy notice version, and submission time. The transactional outbox excludes the email. A unique active digest prevents duplicate active submissions. Rejected cases free the digest. Approved cases retain it. A human recovery flow for subsequent requests is pending.
- GET `api/v1/registrations/{reference}/status` requires a matching verified session. POST `api/v1/registrations/{reference}/additional-information` accepts text only while status is more. Results are versioned separately from submissions. Older and duplicate statuses cannot supersede newer results. Terminal statuses require manual reconciliation for any correction.
- GET `api/v1/patient/hn` and GET `api/v1/patient/card` require an approved result, verified session and the current reference or matching X-Registration-Reference header. They return only the HN. POST `api/v1/auth/email/clear` invalidates the session.

## Delivery evidence and release gaps

Each challenge or accepted transition inserts one mocked delivery receipt into email_notifications. Its unique key is a challenge UUID or a request UUID with direction and version. Template identifiers are otp, submitted, review, more, approved, rejected. Receipts record locale, delivery status and time. They contain no email address, raw OTP, document number or HN. A mocked receipt is never proof of live delivery.

Before any external release, remove response codes from the mock transport and implement separately reviewed queued SMTP delivery, retry monitoring, bounce handling, redacted templates, signed short-lived result links, and renewed identity assurance. Review translations for all six requested languages. Current interface supports Thai and English and records six notification preferences. Protect request UUIDs in server access logs, confirm session security, establish retention and deletion rules, verify patient matching policy, and review the hospital privacy notice. Keep the demonstration local until all checks pass.
