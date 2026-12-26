# Installation and deployment

## XAMPP

1. Install a supported XAMPP release with PHP 8+, Apache, MySQL/MariaDB, PDO MySQL, mbstring, Fileinfo, and GD with WebP support enabled.
2. Place the project under `C:\xampp\htdocs\shaadi`.
3. Start Apache and MySQL from the XAMPP Control Panel.
4. In phpMyAdmin, create `freemilan` using `utf8mb4_unicode_ci` and import `database/database.sql`.
5. Add the untracked `config/local.php` file shown in [README.md](README.md) with local database credentials and an absolute private photo directory.
6. In `php.ini`, set `upload_max_filesize=5M`, `post_max_size=26M`, and `max_file_uploads=5` or higher; restart Apache after changes.
7. Visit `http://localhost/shaadi/`, register, and test the member flows and photo upload.
8. Promote an account to administrator only through the database account you control; see [README.md](README.md).

For an existing database, apply only migrations that are not already recorded in `schema_migrations`; use [DATABASE_SETUP.md](DATABASE_SETUP.md) for the safe sequence and backup guidance. New installations can use the updated `database/database.sql`.

Set `APP_BASE_URL` in `config/local.php`; to test password recovery locally without mail, enable `PASSWORD_RESET_DEV_TOKEN_DISPLAY` there while `APP_ENV` remains `development`.

For an existing database, back it up and apply any missing migrations in order. Migrations `005` and `006` add saved profiles/views and partner preferences, `007` adds moderator roles, and `008` adds optional expanded profile details. Verify each migration in `schema_migrations`; the application does not apply migrations automatically.

The public Privacy and Terms pages are drafts and require review before launch. The Contact page intentionally does not publish an email or phone number until the site owner configures a verified, monitored support channel.

## Shared PHP hosting / InfinityFree

1. Create a database in the hosting control panel and note the assigned host, database name, username, and password.
2. Import `database/database.sql` through phpMyAdmin. Some hosts require removing its initial `CREATE DATABASE` and `USE freemilan` statements because they assign database names.
3. Upload the application files using the provider's File Manager or FTP. Keep `config/local.php` outside the public web root if the hosting layout allows it.
4. Configure production database credentials, set `APP_ENV=production`, enable HTTPS, and set an absolute writable photo directory plus `APP_BASE_URL`. If uploads must be stored under the web root, use the protected `uploads/` directory and verify `.htaccess` is honored.
5. Confirm that the provider supports the required PHP extensions (including Fileinfo and GD/WebP), InnoDB, foreign keys, file uploads, and `.htaccess` directives.
6. Test registration, sign-in, password change, account deactivation, profile editing/visibility, photo upload/deletion, search, interest acceptance, block/unblock, reports, inbox unread counts, message history paging, and message throttling using two test accounts.
7. If password recovery is required, configure `PASSWORD_RESET_EMAIL_ENABLED=true` and a valid `PASSWORD_RESET_FROM_EMAIL`; confirm that the host provides working `mail()` delivery. Recovery remains unavailable when delivery is not configured.
8. Remove test accounts and verify the host's error display is disabled.

Shared hosting capabilities change, and this project has not been validated on InfinityFree. Email delivery, background work, large backups, and advanced security controls are not provided here. Use the provider's phpMyAdmin for database exports, and keep backups private.

## Troubleshooting

- Database unavailable: verify `config/local.php`, the database host, and that MySQL is running.
- Blank or generic error: review Apache/PHP logs locally; do not enable detailed errors on a public host.
- Missing styles: make sure `assets/css/style.css` was uploaded and the app is opened at its project URL.
- "Unknown database": create the database first and import the schema into it.
