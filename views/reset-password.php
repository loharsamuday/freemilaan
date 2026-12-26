<?php
$resetToken = $_GET['token'] ?? '';
$resetLinkIsValid = false;
if (is_string($resetToken) && preg_match('/\A[a-f0-9]{64}\z/', $resetToken)) {
    $statement = $pdo->prepare(
        "SELECT 1
         FROM password_reset_tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > NOW() AND u.status = 'active'"
    );
    $statement->execute([hash('sha256', $resetToken)]);
    $resetLinkIsValid = (bool) $statement->fetchColumn();
}
?>
<section class="auth-shell">
    <div class="auth-aside"><span class="eyebrow">Secure account recovery</span><h1>Choose a new password.</h1><p>Reset links expire after <?= password_reset_ttl_minutes() ?> minutes and can only be used once.</p></div>
    <div class="form-card">
        <?php if ($resetLinkIsValid): ?>
            <h2>Set a new password</h2><p class="muted">Use at least 10 characters.</p>
            <form method="post" action="?page=reset-password&amp;token=<?= e($resetToken) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="token" value="<?= e($resetToken) ?>">
                <label>New password<input name="password" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
                <label>Confirm new password<input name="password_confirm" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
                <button class="button button-wide" type="submit">Update password</button>
            </form>
        <?php else: ?>
            <h2>Reset link unavailable</h2><p class="muted">This link may have expired or already been used. Request a new one to continue.</p>
            <a class="button button-wide" href="?page=forgot-password">Request another link</a>
        <?php endif; ?>
    </div>
</section>
