# Security checklist

Implemented in this starter:

- PDO prepared statements with native prepares.
- Password hashing and verification using PHP's password API.
- CSRF tokens on state-changing forms.
- HTML output escaping for user-entered content.
- Session cookie `HttpOnly`, `SameSite=Lax`, and HTTPS `Secure` flags when HTTPS is detected.
- Session ID regeneration at sign-in and registration.
- Server-side age, email, password-length, and required-field validation.
- Basic email-based sign-in throttling.
- Password reset uses cryptographically random tokens, stores only SHA-256 token hashes, expires links, invalidates previous links, rate-limits requests, and increments a session version to invalidate existing logins.
- Password reset responses do not disclose whether an email belongs to an account; token links are only shown in development when an explicit flag is enabled.
- Password changes require the current password, rotate the session version, and refresh the current session; account deactivation invalidates active sessions.
- Server-side role checks distinguish moderators from administrators; moderators review reports/profiles/photos, while account and role tools are administrator-only.
- Moderation and staff-management actions require CSRF tokens and reason notes and create audit records. Role/status changes invalidate sessions, and safeguards protect the last active administrator.
- Accepted-connection checks before messaging; per-account message throttling; conversation block/report controls; blocking prevents discovery and further messaging.
- Profile photos are limited to JPEG, PNG, WebP, and AVIF (when GD AVIF decoding is available); server-side validation checks actual image structure, MIME detection, file size, and pixel dimensions, then re-encodes and resizes uploads to AVIF (with WebP fallback), stripping metadata.
- Photo files receive random names, are stored outside the web root by default, and are served through an authenticated endpoint with path checks and `nosniff`.
- If storage is explicitly configured under the web root, the provided `uploads/.htaccess` denies direct web access; the endpoint still enforces account visibility and block rules.
- Configuration, database, app, and view directories have Apache access restrictions.

Before any public launch:

- Add a secure one-time installation/bootstrap process and independent admin authentication or role provisioning.
- Configure and verify production password-reset email delivery; add email verification with expiring, hashed tokens.
- Add account deactivation/deletion and privacy controls, audit-log retention rules, and operational monitoring.
- Add independent review of moderation decisions and complete a security review of rate-limit and account-management behavior.
- Review reverse-proxy HTTPS detection, session behavior, authorization, privacy, and database access on the actual host.
- Reviewed photos are visible only after both profile and photo approval.
- Define contact-channel ownership and review the draft Privacy/Terms pages before public launch. Add tested schema migrations, verified private backups, and recovery procedures.
- Complete an independent security review and run functional, accessibility, and browser tests.
