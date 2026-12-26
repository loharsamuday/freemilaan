<?php
$developmentResetLink = null;
if (password_reset_dev_display_enabled()) {
    $candidate = $_SESSION['dev_reset_link'] ?? null;
    unset($_SESSION['dev_reset_link']);
    if (is_string($candidate)) {
        $developmentResetLink = $candidate;
    }
} else {
    unset($_SESSION['dev_reset_link']);
}
?>
<section class="auth-shell">
    <div class="auth-aside"><span class="eyebrow">Account recovery</span><h1>A fresh start is one step away.</h1><p>Enter the email address on your account. If it is active, we will provide reset instructions when delivery is configured.</p></div>
    <form class="form-card" method="post" action="?page=forgot-password">
        <h2>Reset your password</h2><p class="muted">For privacy, the response is the same whether or not an account matches.</p>
        <?= csrf_field() ?><input type="hidden" name="action" value="forgot_password">
        <label>Email address<input name="email" type="email" required autocomplete="email" maxlength="190"></label>
        <button class="button button-wide" type="submit">Send reset instructions</button>
        <p class="form-foot"><a href="?page=login">Back to sign in</a></p>
    </form>
</section>
<?php if ($developmentResetLink): ?>
    <aside class="development-reset-notice" role="status">
        <strong>Local development reset link</strong>
        <p>This one-time link is shown only when development token display is explicitly enabled. Never enable that option in production.</p>
        <a href="<?= e($developmentResetLink) ?>">Continue to password reset</a>
    </aside>
<?php endif; ?>
