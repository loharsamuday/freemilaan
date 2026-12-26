# Administrator and moderator setup

FreeMilaan uses the `users.role` field. There is no default staff account or separate staff login. The moderation route and every staff action are authorized server-side.

1. Register a normal account through the site.
2. Confirm the account belongs to you.
3. In phpMyAdmin, select the `freemilan` database and run the following query, replacing the address with your account's email:

```sql
UPDATE users
SET role = 'admin'
WHERE email = 'your-address@example.com'
  AND role = 'user'
  AND status = 'active';
```

4. Sign out and sign back in. Staff roles are refreshed at sign-in.
5. Open `http://localhost/shaadi/?page=admin`.
6. To appoint moderators, use **Members and roles**, search for the member, choose the moderator role, and enter a reason. Role changes are recorded and invalidate that account's existing sessions.

## Permission tiers

- **Moderator:** review and search abuse reports, profiles, and photos; view private photos for review; inspect and filter the moderation activity log. Moderators cannot change member account status or staff roles.
- **Administrator:** all moderator permissions, plus search/filter member accounts, suspend/reactivate member or moderator accounts, and assign/revoke moderator and administrator roles. The final active administrator cannot be demoted or deactivated.

All staff actions require a moderation note and are written to `admin_moderation_actions`. Role and account-status changes invalidate existing sessions. Removing a moderator preserves audit entries while anonymizing the removed moderator reference. Administrator accounts cannot be permanently deleted through member settings; deprovision them through an authorized database owner only after considering audit retention.

## Database migration

For an existing installation, back up the database and apply `database/migrations/007_moderator_role.sql` after migrations `002` through `006`. It adds the `moderator` role and allows audit history to remain when a moderator account is removed. New installations get this schema from `database/database.sql`.

Only promote accounts you control. Do not share administrator credentials or expose database setup instructions on a public deployment.
