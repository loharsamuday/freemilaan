<?php
declare(strict_types=1);
$defaultVerifyUrl = $depIsLocal ? ($depCfg['live_site_url'] !== '' ? $depCfg['live_site_url'] : $depCfg['local_site_url']) : ($depCfg['live_site_url'] !== '' ? $depCfg['live_site_url'] : ('http' . (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 's' : '') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')));
?>
<div class="dbm-card">
    <div class="dbm-card-header"><h2>Page 9: Deployment Testing &amp; Live Verification</h2></div>
    <div class="dbm-card-body">
        <p class="dbm-muted">Runs real HTTP checks via cURL against your local or live deployed website: Homepage, PHP execution, Session flags, DB health, Login CSRF, Admin auth guard, Photo endpoint guard, CSS/JS loading, 404 routing, Register page, and <code>/config/database.php</code> security block.</p>
        <form id="dep-verify-form" style="display:flex;flex-wrap:wrap;gap:0.6rem;align-items:end;margin:1rem 0;">
            <label class="dep-field" style="flex:1;min-width:260px;margin:0;">
                <strong>Target Website URL</strong>
                <input type="url" name="site_url" value="<?= e($defaultVerifyUrl) ?>" placeholder="https://your-domain.infinityfreeapp.com" required>
            </label>
            <button type="submit" class="dbm-btn dbm-btn-primary">Run Verification Tests</button>
        </form>
        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>Test</th><th>Status</th><th>Result Details</th></tr></thead>
                <tbody id="dep-verify-body">
                    <tr><td colspan="3" class="dbm-muted">Enter a URL and click "Run Verification Tests" to generate a real PASS/FAIL/WARNING report.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
