<?php
declare(strict_types=1);
$cmdBlock = static function (string $cmd): string {
    return '<div class="dep-cmd-block"><code>' . e($cmd) . '</code><button type="button" class="dep-copy-btn" data-copy="' . e($cmd) . '">Copy</button></div>';
};
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 5: InfinityFree FTP Deployment Setup</h2>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <a class="dbm-btn dbm-btn-success dbm-btn-sm" href="?page=deploy&amp;section=quick-setup">★ FTP Login Form</a>
            <?php if ($depIsLocal): ?>
                <button type="button" class="dbm-btn dbm-btn-primary dbm-btn-sm" data-dep-action="test-ftp">Test FTP Connection</button>
            <?php endif; ?>
        </div>
    </div>
    <div class="dbm-card-body">
        <div id="dep-ftp-result"></div>

        <div class="dbm-grid-2">
            <div>
                <h3>1. Where to Find InfinityFree FTP Details</h3>
                <ol>
                    <li>Open <strong>InfinityFree Client Area → Hosting Account → FTP Details</strong>.</li>
                    <li>Copy:
                        <ul>
                            <li><strong>FTP Hostname</strong> (from your hosting FTP details panel)</li>
                            <li><strong>FTP Username</strong> (from your hosting FTP details panel)</li>
                            <li><strong>FTP Password</strong> (your hosting/vPanel FTP password)</li>
                        </ul>
                    </li>
                    <li>Check the exact document root in File Manager:
                        <ul>
                            <li>Default subdomain: usually <code>/htdocs/</code></li>
                            <li>Addon/custom domain: usually <code>/yourdomain.com/htdocs/</code></li>
                        </ul>
                    </li>
                </ol>
                <p class="dbm-muted"><strong>FTP vs FTPS:</strong> Always prefer <strong>FTPS (TLS over port 21)</strong> so passwords and files travel encrypted. Only fall back to plain FTP if your host rejects TLS certificates.</p>
            </div>
            <div>
                <h3>2. Configure GitHub Actions Secrets (Recommended)</h3>
                <p class="dbm-muted">Go to <strong>GitHub Repository → Settings → Secrets and variables → Actions → New repository secret</strong>:</p>
                <div class="dbm-table-wrap">
                    <table class="dbm-table">
                        <thead><tr><th>Secret Name</th><th>Value</th></tr></thead>
                        <tbody>
                            <tr><td class="dbm-mono">FTP_HOST</td><td>Hostname from InfinityFree panel</td></tr>
                            <tr><td class="dbm-mono">FTP_USERNAME</td><td>Your FTP username</td></tr>
                            <tr><td class="dbm-mono">FTP_PASSWORD</td><td>Your FTP password (encrypted by GitHub)</td></tr>
                            <tr><td class="dbm-mono">FTP_TARGET_DIR</td><td>Exact path ending in <code>/</code> (e.g. <code>/htdocs/</code>)</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="dbm-muted" style="margin-top:0.65rem;">Optional Repository <strong>Variable</strong> (not secret): <code>LIVE_SITE_URL</code> (e.g. <code>https://your-site.infinityfreeapp.com</code>) for post-deploy HTTP smoke checks.</p>
            </div>
        </div>

        <h3>3. Optional Local FTP Config (for Direct Deploy / FTP Test Button)</h3>
        <p class="dbm-muted">Copy <code>config/deploy.example.php</code> to <code>../freemilan-private/deploy.local.php</code> (preferred, outside htdocs) or <code>config/deploy.local.php</code> (gitignored &amp; blocked by <code>.htaccess</code>). Never commit it.</p>
        <?= $cmdBlock('copy config\deploy.example.php config\deploy.local.php') ?>
        <p class="dbm-muted">Current local config status: <strong><?= $depCfg['ftp_configured'] ? 'Configured' : 'Not configured' ?></strong> · Source: <span class="dbm-mono"><?= e($depCfg['config_source']) ?></span></p>
    </div>
</div>
