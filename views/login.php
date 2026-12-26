<section class="auth-shell">
    <div class="auth-aside"><span class="eyebrow">Welcome back</span><h1>Your next chapter starts here.</h1><p>Sign in to pick up where you left off.</p></div>
    <form class="form-card" method="post" action="?page=login">
        <h2>Sign in</h2><p class="muted">Use your email and password.</p>
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <label>Email address<input name="email" type="email" required autocomplete="email" maxlength="190"></label>
        <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
        <p class="form-foot"><a href="?page=forgot-password">Forgot your password?</a></p>
        <button class="button button-wide" type="submit">Sign in</button>
        <p class="form-foot">New here? <a href="?page=register">Create a free account</a></p>
    </form>
</section>
