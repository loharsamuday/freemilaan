# Database setup

## Fresh XAMPP install

1. Start MySQL/MariaDB from the XAMPP Control Panel.
2. Create the `freemilan` database with `utf8mb4_unicode_ci` in phpMyAdmin.
3. Import `database/database.sql` into that empty database.
4. Configure the local database connection in the protected, untracked `config/local.php`.
5. Verify the migration rows in `schema_migrations`; the current schema records versions `001` through `008`.

The schema creates application tables with InnoDB, foreign keys, and indexes. It does not create test members or default administrator credentials.

## Existing database

Do not re-import `database/database.sql` over a database containing application data. It uses `CREATE TABLE IF NOT EXISTS` and is a fresh-install schema, not a migration runner.

1. Create a private backup outside the web root and verify that the dump file is non-empty.
2. Check `schema_migrations` and the actual table definitions before applying updates.
3. Apply only migrations that are not already present, in order:
   - `database/migrations/002_profile_photos.sql`
   - `database/migrations/003_password_recovery.sql`
   - `database/migrations/004_admin_moderation.sql`
   - `database/migrations/005_saved_profiles_and_views.sql`
   - `database/migrations/006_partner_preferences.sql`
   - `database/migrations/007_moderator_role.sql`
   - `database/migrations/008_expanded_profile_details.sql`
4. Verify each migration row and the expected tables/columns after import.

The migration files are SQL scripts and are applied explicitly; the application does not currently run migrations automatically. Migrations `004` through `008` add or modify moderation/profile fields and preserve existing account/profile rows.

## Import with the XAMPP command line

From the project directory in Command Prompt (`cmd.exe`), an existing database migration can be imported with:

```text
C:\xampp\mysql\bin\mysql.exe --user=root --database=freemilan < database\migrations\008_expanded_profile_details.sql
```

Add the correct host/user options for your local setup. Avoid placing database passwords in command history. XAMPP installations may use an empty local root password; never expose that configuration on a public server.

## Current database scope

The schema contains account/profile, photo, interest/connection, message, blocking/reporting, password-reset, moderation-audit, saved-profile, profile-view, and partner-preference tables. Migration `007` adds the moderator role and preserves audit history when a moderator account is removed. Migration `008` adds optional family, language, lifestyle, interests, and partner-expectation profile fields. Saved searches, installer state, health checks, notifications, and content-management tables remain future work.
