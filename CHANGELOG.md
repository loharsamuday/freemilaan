# Changelog

## 2026-12-20

- Fixed `require_login()` redirect path (`./?page=login`) so unauthenticated `photo.php` requests redirect cleanly instead of looping on `photo.php?page=login`.
- Fixed Windows directory/file access checks in `profile_photo_directory()`, `profile_photo_path()`, and `photo.php` (`is_readable`/`is_writable` false-negatives under restricted ACLs; read-only photo serving no longer requires directory write access).
- Fixed `views/search.php` filter form submission by adding the missing hidden `page=search` field so browser GET submissions stay on the search route.
- Fixed HTTP 404/403 status timing for `view-profile` and `messages` by validating availability and conversation authorization in `index.php` before `views/layout.php` emits HTML output, avoiding `200 OK` wire headers and truncated HTML.
- Updated `redirect_to_current_page()` to include all public pages, preserve `id` for `view-profile`, and retain search filter parameters on validation errors.
- Fixed `toggle_saved_profile` redirect whitelist (`matches`) and updated `views/matches.php` to reflect saved state and preserve the matches context on interest submission.
- Hardened `send_interest`, `respond_interest`, `block_user`, and `report_user`: eliminated fake success messages on stale/non-existent IDs, added transactional `FOR UPDATE` locking, blocked duplicate/reverse pending or already-connected interests, and verified target account existence/active status.
- Filtered blocked and inactive accounts from `views/interests.php` and `views/dashboard.php` pending-interest and unread-message counters; added message links for accepted sent interests.
- Fixed `admin_moderate_photo()` and `delete_profile_photo()` primary-photo selection so approving a second photo clears prior pending primary flags and deleting a primary photo prefers approved photos over rejected ones.
- Prevented `admin_update_role()` from assigning staff roles to suspended or deactivated accounts, and skipped admin-only member queries in `views/admin.php` for moderator sessions.
- Tightened registration birth-date bounds (`today -18 years` to `today -120 years`), login IP truncation (`45` chars), and logout session cookie deletion options.
- Added automated end-to-end HTTP workflow regression suite `tests/test_workflows.php`.
- Added saved profiles, detailed member profile pages, profile-view history, and dashboard view summaries.
- Added partner preference editing, height/marital-status profile fields, and explained compatibility scoring with religion/community kept as soft indicators.
- Added profile visibility controls and server-side password confirmation during registration.
- Added authenticated password changes, account deactivation, and blocked-account management.
- Added permanent member-account deletion with password confirmation, message removal, private-photo cleanup, and administrator self-deletion protection.
- Added validated profile-search filters for age, height, gender, marital status, location, education, and occupation, with result counts and pagination.
- Completed role-based admin moderation: moderators can search and page through report, profile, and photo queues; administrators also manage member/moderator status and roles.
- Added moderation activity filters, 30-day member/action metrics, required audit notes, session invalidation on role/status changes, and safeguards for the last active administrator.
- Added migration `007_moderator_role.sql` and refreshed administrator, database, and validation documentation.
- Improved messaging with inbox previews and unread counts, 50-message history pages, a 12-message-per-minute account limit, and block/report actions inside conversations.
- Added optional family, sibling, language, lifestyle, hobby, and partner-expectation profile details with validation and approved-profile visibility; added migration `008_expanded_profile_details.sql`.
- Added public About, How it works, Safety, FAQ, and Contact pages, plus clearly labeled Privacy and Terms drafts.
- Enabled GD in the local XAMPP PHP configuration and verified real photo uploads and invalid-image rejection through Apache.
- Added additive migrations `005_saved_profiles_and_views.sql` and `006_partner_preferences.sql`; both were applied to the existing local XAMPP database after private backups.
- Added database, administrator, and InfinityFree setup notes.

## Existing foundation

- Added PHP/PDO account registration, sign-in, logout, basic profiles, search, interests, connections, messaging, blocking, and reports.
- Added validated profile-photo uploads, primary-photo selection, and authenticated photo delivery.
- Added single-use password recovery tokens with session invalidation.
- Added report, profile, photo, and member moderation with audit notes.
