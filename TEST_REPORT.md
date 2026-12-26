# Validation report

Date: 2026-12-20

## Current progress estimate

Compared with the complete master brief, implementation is approximately **40% complete (rough estimate, ±5%)**. The estimate weighs product capability rather than line count. The essential MVP journey is roughly **70% complete**: core account/profile, search/matching, connection, messaging, safety, and moderation paths exist, but verification, notifications, operations tooling, and broader automation remain.

| Area | Current status |
|---|---|
| Core account access | Registration, sign-in/out, CSRF, password reset/change, account deactivation/deletion, and session invalidation; email verification and broader account settings remain. |
| Profiles and photos | Editing, visibility, height/marital status, optional family/language/lifestyle/interests/expectations details, validated uploads, primary photo, and moderation; profile wizard, thumbnails/re-encoding, and reordering remain. |
| Discovery and matching | Text search, age/height/gender/marital-status/location/education/occupation filters, pagination, preferences, and explained weighted scores; saved searches, reciprocal scoring, and more profile data remain. |
| Connections | Interests, acceptance/rejection, connections, inbox previews/unread counts, paginated message history, 12-per-minute send throttling, conversation block/report controls, and reports; notifications remain. |
| Saved profiles/views | Saved shortlist, member details, unique profile-view history, and recent-view dashboard sections are implemented. |
| Administration | Moderator report/profile/photo review; administrator-only account and role tools; searchable queues, audit filters, and 30-day activity metrics. Application settings and content management remain. |
| Operations | SQL schema/migrations and setup documentation exist; guided installer, health checks, application error dashboard, and managed backups/restore remain. |
| Public pages and deployment | About, How it works, Safety, FAQ, and Contact pages are present; Privacy and Terms are clearly marked drafts needing review. InfinityFree deployment remains unverified. |

## Checks run

- XAMPP PHP CLI 8.2.12 lint passed for 30 project PHP files (excluding the private local configuration file).
- `node --check assets\js\app.js` passed.
- `php tests\test_matching.php` passed, including score and invalid-preference cases.
- `php tests\test_search.php` passed, including normalization and malformed/range validation.
- `php tests\test_account_deletion.php` passed against the local database, including password rejection, admin protection, cascaded message/login-attempt removal, and photo-file cleanup.
- A fresh `database/database.sql` import was tested in an isolated temporary database: 15 tables and 6 migration rows were verified; the temporary database was removed.
- Migrations `005_saved_profiles_and_views.sql` and `006_partner_preferences.sql` were applied to the existing local database after private backups were created outside the web root. The existing user/profile row counts remained unchanged.
- A transactional SQL smoke test verified saved-profile uniqueness and profile-view upsert behavior, then rolled back all test rows.
- Browser smoke test passed for sign-in, search results, profile details, saving/removing a profile, recently viewed profiles, saving preferences, compatibility results, password change, and account deactivation using synthetic test accounts. The accounts were signed out/deactivated and removed afterward.
- The signed-out saved-profile route redirected to login; the public home and registration routes returned expected content.
- Live XAMPP photo smoke test passed after enabling GD: a temporary account uploaded and retrieved a generated PNG, invalid image data was rejected without replacing the valid photo, and the photo, temporary image, and account were removed.
- Account deletion integration tests passed against the local database: current-password checks, administrator self-deletion protection, message/login-attempt cascades, and private photo cleanup were verified. An HTTP smoke test also verified explicit confirmation, wrong-password rejection, successful deletion, and session invalidation; its temporary account was removed.
- Live search smoke test passed against 13 temporary approved profiles: pagination returned 12 then 1 result, filters combined correctly, literal `%` was treated as a character, and invalid ranges displayed an error. All 14 temporary accounts were removed.
- Search filter unit tests passed. A live XAMPP search test verified 12-result pagination over 13 profiles, page navigation, combined age/gender/height/city filters, literal wildcard escaping, and invalid-range feedback; all 14 temporary accounts were removed.
- PHP lint passed for all 42 project PHP files, excluding the private local configuration.
- `tests/test_messaging.php`, `tests/test_profile_details.php`, `tests/test_admin_tools.php`, `tests/test_matching.php`, `tests/test_search.php`, and `tests/test_account_deletion.php` all passed.
- Live admin-panel checks passed with isolated synthetic accounts: members received HTTP 403 for the moderation route; moderators could filter/review reports, profiles, and photos and retrieve pending photos, but received HTTP 403 for account/role actions. Admins could assign and revoke moderator roles, suspend/reactivate accounts, and filter the member and activity queues. Role changes were audited and invalidated existing sessions; the last-active-admin deactivation safeguard was exercised.
- Migration `007_moderator_role.sql` was applied after a verified private database backup. The live schema contains the `user`/`moderator`/`admin` role enum, nullable moderator audit references with `ON DELETE SET NULL`, and the `007_moderator_role` migration record. The fresh-install schema and database setup instructions include migration 007.
- Live messaging checks verified unread counts/latest previews, chronological 50-message pages, invalid-page feedback, send-rate-limit feedback, and conversation report/block behavior. Temporary accounts and messages were removed.
- Live profile checks verified saving all optional expanded fields, rejecting invalid sibling counts without mutating saved values, and safely rendering approved profile details to another signed-in member. The admin review queue also displayed and searched the new profile fields.
- All seven public information routes returned HTTP 200; browser inspection confirmed the How it works page and footer navigation render.
- Migration `008_expanded_profile_details.sql` was applied after a verified private backup. All nine optional columns and the migration record were verified; the original user/profile data was preserved.
- An isolated import of the current `database/database.sql` succeeded: 15 tables, 8 migration records, 9 expanded profile columns, and the moderator audit foreign key were verified. The temporary database was removed.
- Post-fix PHP 8.2.12 CLI lint (`php -l`) passed across all 44 project PHP files, and `node --check assets\js\app.js` passed.
- Post-fix test suites `tests/test_account_deletion.php`, `tests/test_admin_tools.php`, `tests/test_matching.php`, `tests/test_messaging.php`, `tests/test_profile_details.php`, `tests/test_search.php`, and the new HTTP workflow regression suite `tests/test_workflows.php` all passed against MariaDB `10.4.32` and the PHP 8.2.12 built-in HTTP server (`output_buffering=0`, zero PHP error-log entries).

## Environment notes and blockers

- Local database: MariaDB 10.4.32; the existing `freemilan` database now records migrations `001` through `008`.
- PDO MySQL, mbstring, Fileinfo, and GD are available. GD was enabled in `C:\xampp\php\php.ini`; PHP CLI confirms JPEG, PNG, and WebP support.
- Password recovery email/dev-link delivery remains disabled in `config/local.php` (`APP_BASE_URL` and delivery flags are not set there; Apache error log showed an earlier recovery test notice at `01:57:07`).
- **NOT TESTED in this debugging pass:** Live Apache `httpd` HTTP requests and `.htaccess` enforcement, live browser DOM/JS execution of `assets/js/app.js`, live `mail()` password-reset email delivery, PHP 8.0 runtime compatibility, and InfinityFree shared-hosting deployment. Privacy and Terms content remains draft material and the Contact page has no verified support address.
- No complete end-to-end automated suite exists yet; the checks above are only the tests actually executed.

This report does not mark unexecuted tests as passed. Continue with the remaining features and validation before any public deployment.
