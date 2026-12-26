# FreeMilaan

FreeMilaan is a lightweight PHP 8+ and MySQL matrimonial application starter for XAMPP and shared PHP hosting. It uses native PHP/PDO and has no Composer or Node.js runtime requirement.

## What is included

- Responsive landing page and account registration/sign-in/sign-out.
- Password hashing, CSRF validation, session ID regeneration, account status checks, and basic sign-in throttling.
- Password recovery using expiring, single-use, hashed tokens and session-version invalidation.
- Password changes, account deactivation, permanent member-account deletion, profile visibility, and a manageable blocked-account list.
- Editable profile details including optional family structure, languages, lifestyle, interests, and partner expectations; profile visibility and partner preferences; authenticated profile search with age, height, gender, marital-status, location, education, and occupation filters plus pagination.
- Preference-based compatibility scores with explanations, saved-profile shortlists, detailed member pages, and recent profile-view history.
- Multi-photo profile uploads with server-side type, size, and dimension validation; primary-photo selection and deletion.
- Interest requests, acceptance/decline, connection-gated messaging with inbox previews, unread counts, paginated history, per-account send throttling, conversation block/report controls, and profile reports.
- Public About, How it works, Safety, FAQ, and Contact pages, plus clearly labeled draft Privacy and Terms pages.
- Role-based moderation panel with searchable, paginated report/profile/photo queues, a filterable audit log, and 30-day activity metrics. Moderators review content; admins also manage member accounts and staff roles.
- MySQL schema with indexes, constraints, and foreign keys.
- Setup, security, and validation notes.

This is a working foundation, not the complete feature set described in the original product brief. Email verification, saved searches, admin application settings, a guided installer, database health/backup tools, and full test automation are not implemented yet. Privacy and Terms pages are drafts that require legal and operational review; a verified support contact has not been configured. Member-account deletion requires the current password and explicit confirmation, removes message history and private photos, and cannot be undone; administrator accounts must be deprovisioned by the database owner so moderation history remains attributable. Religion and community preferences only contribute soft compatibility points and never filter out profiles. Photo moderation is implemented, and uploaded photos are automatically resized and re-encoded to AVIF (with WebP fallback); photo reordering is not implemented. Do not deploy it as a finished public matrimonial service without completing those features and a security review.

## Requirements

- PHP 8.0+ with PDO MySQL, mbstring, Fileinfo, and GD image support enabled (including AVIF and/or WebP encoding for compressed photo storage).
- MySQL 5.7+ or MariaDB with InnoDB support.
- Apache with `.htaccess` enabled (or equivalent access restrictions).

## Quick start

1. Copy the project into XAMPP's `htdocs` directory.
2. Create a MySQL database named `freemilan` with `utf8mb4` charset.
3. Import `database/database.sql` using phpMyAdmin. If you have already created the database using a different name, remove the first `CREATE DATABASE` and `USE freemilan` statements before import.
4. Create `config/local.php` using the pattern below and set your local credentials. Do not commit this file.
5. Open the project through Apache (for example `http://localhost/shaadi/`), register a user, and sign in.

Example `config/local.php`:

```php
<?php
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'freemilan');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
define('PROFILE_PHOTO_DIR', 'C:\\xampp\\freemilan-private\\profile-photos');
define('APP_BASE_URL', 'http://localhost/shaadi');
```

Never use the example credentials on a public server. Configure production credentials using environment variables or a protected configuration file located outside the document root.

Photo storage defaults to a private directory outside the web root. Set `PROFILE_PHOTO_DIR` or `FREEMILAN_PROFILE_PHOTO_DIR` to an absolute, writable path. If your host only permits writing beneath the web root, use a subdirectory under `uploads/` (where `.htaccess` denies direct access) and verify that the host honors Apache access rules. The defaults are 5 photos, 5 MB each; override `PROFILE_PHOTO_MAX_COUNT` or `PROFILE_PHOTO_MAX_BYTES` in `config/local.php` to change them. Configure PHP's `upload_max_filesize` to at least `5M`, `post_max_size` to at least `26M`, and `max_file_uploads` to at least `5`.

For an existing database, apply migrations `002_profile_photos.sql`, `003_password_recovery.sql`, `004_admin_moderation.sql`, `005_saved_profiles_and_views.sql`, `006_partner_preferences.sql`, `007_moderator_role.sql`, and `008_expanded_profile_details.sql` once, in order, from `database/migrations/`. Back up existing data first. New installations can import the updated `database/database.sql`.

Password recovery delivery is disabled by default. To enable PHP `mail()` delivery, set `APP_BASE_URL` to the application's absolute URL, and set `PASSWORD_RESET_EMAIL_ENABLED=true` and `PASSWORD_RESET_FROM_EMAIL` to a valid sender address in the environment or `config/local.php`. For local testing without mail, set `PASSWORD_RESET_DEV_TOKEN_DISPLAY=true` in the local config while `APP_ENV` is `development`; the link is only displayed for loopback requests to `localhost`/`127.0.0.1`/`::1`. The one-time link is shown only on the local recovery page; production mode never displays it. Never enable the development flag on a public deployment. Reset links expire after 30 minutes; requests are limited to 3 per account per hour.

Local-only recovery config example:

```php
define('PASSWORD_RESET_DEV_TOKEN_DISPLAY', true);
```

Migration `004_admin_moderation.sql` adds profile/photo review states and the moderation audit table. Existing profile and photo rows are preserved as approved; new profiles and uploaded photos start pending review.

Migration `008_expanded_profile_details.sql` adds optional family type/values, sibling count, languages, lifestyle, interests, and partner-expectation fields. These fields are displayed only to signed-in members when the profile is visible and approved; they remain blank unless the member chooses to share them.

## Administrator

Create your own account, then promote it using the database owner account in phpMyAdmin:

```sql
UPDATE users SET role = 'admin' WHERE email = 'your-address@example.com';
```

The moderation page is available at `?page=admin` after signing in. Moderators can search and page through report, profile, and photo queues, review private photos, and inspect/filter the activity log. Admins additionally manage member and moderator account status and roles. Every moderation, account, and role change requires a note and is recorded; role/status changes invalidate existing sessions. The panel includes 30-day new-member and moderation-action metrics. See [ADMIN_SETUP.md](ADMIN_SETUP.md) for provisioning and role details.

## Local configuration

`APP_ENV` and `APP_BASE_URL` can be provided through environment variables. Database settings can be set the same way, or in the untracked `config/local.php`. The application intentionally displays a generic database-unavailable message and writes technical detail to the PHP error log.

## Deployment

See [INSTALLATION.md](INSTALLATION.md) for local setup, [DATABASE_SETUP.md](DATABASE_SETUP.md) for schema imports/migrations, [ADMIN_SETUP.md](ADMIN_SETUP.md) for safe admin provisioning, [DEPLOYMENT_INFINITYFREE.md](DEPLOYMENT_INFINITYFREE.md) for shared-hosting notes, and [SECURITY_CHECKLIST.md](SECURITY_CHECKLIST.md) before exposing the site publicly.
