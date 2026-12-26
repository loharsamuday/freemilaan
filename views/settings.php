<section class="page-heading"><span class="eyebrow">Account security</span><h1>Your settings.</h1><p>Change your password, deactivate your account, or permanently delete your data.</p></section>
<div class="two-column settings-grid">
    <form class="form-card" method="post" action="?page=settings">
        <h2>Change password</h2><p class="muted">Other active sessions will be signed out after the change.</p>
        <?= csrf_field() ?><input type="hidden" name="action" value="change_password">
        <label>Current password<input name="current_password" type="password" required autocomplete="current-password"></label>
        <label>New password <span class="hint">10–1024 characters</span><input name="new_password" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
        <label>Confirm new password<input name="password_confirm" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
        <button class="button" type="submit">Update password</button>
    </form>
    <section class="form-card">
        <h2>Deactivate account</h2><p class="muted">Your account becomes unavailable for sign-in and discovery. Existing data remains stored; an administrator can reactivate the account.</p>
        <form method="post" action="?page=settings" data-confirm="Deactivate your account and sign out? Your data will not be deleted.">
            <?= csrf_field() ?><input type="hidden" name="action" value="deactivate_account">
            <label>Current password<input name="current_password" type="password" required autocomplete="current-password"></label>
            <button class="button button-light" type="submit">Deactivate account</button>
        </form>
    </section>
</div>
<?php if (($user['role'] ?? '') === 'admin'): ?>
    <section class="form-card">
        <h2>Administrator account deletion</h2>
        <p class="muted">Administrator accounts cannot be deleted here so moderation history remains attributable. Ask the database owner to deprovision this account.</p>
    </section>
<?php else: ?>
    <form class="form-card" method="post" action="?page=settings" data-confirm="Permanently delete your account, profile, photos, and messages? This cannot be undone.">
        <h2>Permanently delete account</h2>
        <p class="muted">This removes your profile, photos, messages, saved profiles, preferences, and account. Some anonymous moderation audit records may remain. This cannot be undone.</p>
        <?= csrf_field() ?><input type="hidden" name="action" value="delete_account">
        <label>Current password<input name="current_password" type="password" required autocomplete="current-password"></label>
        <label class="check-label"><input name="confirm_deletion" type="checkbox" value="1" required> I understand that deleting my account is permanent.</label>
        <button class="button button-light" type="submit">Permanently delete account</button>
    </form>
<?php endif; ?>
<section class="section"><div class="section-heading"><div><span class="eyebrow">Privacy</span><h2>Manage blocked accounts</h2></div><a href="?page=blocked">Open blocked list →</a></div></section>
