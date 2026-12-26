# InfinityFree deployment notes

This project has not been validated on InfinityFree. Check the provider's current PHP/MySQL versions, extensions, file limits, and terms before deploying.

## Preparation

- Complete local smoke tests and take a private database backup.
- Use a unique production database account/password; do not copy local XAMPP credentials.
- Keep `config/local.php` outside the public directory where the hosting layout allows it.
- If configuration must be inside the site directory, confirm direct HTTP access is denied.
- Verify PDO MySQL, mbstring, Fileinfo, and GD support (AVIF or WebP encoding is required for auto-compressed photo uploads; set `PROFILE_PHOTO_OUTPUT_FORMAT` to `webp` in `config/local.php` if shared hosting CPU is limited or AVIF is unavailable).

## Deployment

1. Create a site and subdomain in the hosting control panel.
2. Create a MySQL database and note its assigned host, database name, user, and password.
3. Manual SQL import is optional: on first request against a new empty database, `DatabaseSchemaManager::ensureInitialized()` automatically creates all required tables, columns, indexes, foreign keys, `app_settings`, `database_migrations`, and `dynamic_schemes` (without dropping or overwriting any existing data). Alternatively, you can still import `database/database.sql` on a fresh database via phpMyAdmin. Never import the fresh-install schema over existing live data. To transfer local XAMPP records without remote MySQL access, export a JSON bundle from `?page=db-manager` locally and import it via `?page=db-manager` online.
4. Upload the project files to the provider's document root, excluding local credentials and private backups.
5. Database switching is automatic via `config/database.php` (no manual edits to `config/app.php` or `app/bootstrap.php` are needed, and `config/local.php` is automatically ignored online even if uploaded). Copy `config/production.example.php` once to a private location (preferred: `../freemilan-private/production.php` outside `htdocs`, or `config/production.php` protected by `.htaccess` and ignored by Git) and fill in your real InfinityFree `DB_PASS` (with `DB_NAME` already set to `if0_43782354_freemilaan`). Set `APP_BASE_URL` there as well. `APP_ENV` automatically resolves to `production` online.
6. Configure a writable photo directory. If files must be stored under the document root, verify that the provider honors the supplied `.htaccess` rules and test direct access is denied.
7. Enable HTTPS and verify secure session cookies and all form submissions.
8. Configure password-reset email only if the provider supports the configured delivery mechanism. PHP `mail()` is not guaranteed; recovery email remains disabled unless explicitly configured.
9. Create and promote an administrator account using [ADMIN_SETUP.md](ADMIN_SETUP.md).
10. Test registration, sign-in, profile visibility, photo moderation, search, interest acceptance, blocking, messaging, reports, and admin moderation.
11. Remove synthetic test accounts and verify production error output does not disclose technical details.

## Known limitations

The project has no guided installer, automatic migration runner, email-verification flow, background worker, automated database backup, or verified restore workflow. Large backups/imports may need to be handled through the provider's phpMyAdmin. Do not store SQL backups in the public web root. No InfinityFree deployment or compatibility claim is made until it has been tested there.
