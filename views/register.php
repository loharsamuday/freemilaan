<section class="auth-shell">
    <div class="auth-aside"><span class="eyebrow">Begin with possibility</span><h1>Make a profile that feels like you.</h1><p>Your basic profile is just the beginning. You can add or change details any time.</p></div>
    <form class="form-card" method="post" action="?page=register">
        <h2>Create your account</h2><p class="muted">Free to join. You must be at least 18.</p>
        <?= csrf_field() ?><input type="hidden" name="action" value="register">
        <label>Full name<input name="full_name" required autocomplete="name" maxlength="100"></label>
        <label>Email address<input name="email" type="email" required autocomplete="email" maxlength="190"></label>
        <div class="form-field phone-field">
            <label for="register-mobile">Mobile number <span class="hint">Exactly 10 digits · visible only to admins</span></label>
            <div class="phone-input-group">
                <select name="country_code" aria-label="Country code" required>
                    <?php foreach (mobile_country_codes() as $code => $codeLabel): ?>
                        <option value="<?= e($code) ?>" <?= $code === '+91' ? 'selected' : '' ?>><?= e($codeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <input id="register-mobile" name="mobile_number" type="tel" required autocomplete="tel-national" inputmode="numeric" minlength="10" maxlength="10" pattern="[0-9]{10}" data-digits-only="10" placeholder="9876543210">
            </div>
        </div>
        <div class="form-row"><label>Gender<select name="gender" required><option value="">Select</option><option value="woman">Woman</option><option value="man">Man</option><option value="nonbinary">Non-binary</option></select></label>
        <label>Date of birth<input name="birth_date" type="date" required max="<?= date('Y-m-d', strtotime('-18 years')) ?>"></label></div>
        <label>Password <span class="hint">10–1024 characters</span><input name="password" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
        <label>Confirm password<input name="password_confirm" type="password" required minlength="10" maxlength="1024" autocomplete="new-password"></label>
        <label class="check-label"><input name="terms" type="checkbox" value="1" required> I agree to use the service respectfully and confirm I am 18 or older.</label>
        <p class="form-foot">Read the <a href="?page=terms">draft terms</a> and <a href="?page=privacy">draft privacy notice</a>.</p>
        <button class="button button-wide" type="submit">Create my free profile</button>
        <p class="form-foot">Already have an account? <a href="?page=login">Sign in</a></p>
    </form>
</section>
