<?php
declare(strict_types=1);
$cmdBlock = static function (string $cmd): string {
    return '<div class="dep-cmd-block"><code>' . e($cmd) . '</code><button type="button" class="dep-copy-btn" data-copy="' . e($cmd) . '">Copy</button></div>';
};
?>
<div class="dbm-card">
    <div class="dbm-card-header"><h2>Page 10: Complete Deployment Documentation (English &amp; Hindi)</h2></div>
    <div class="dbm-card-body">
        <h3>1. Complete Git Workflow (पूरा Git वर्कफ़्लो)</h3>
        <div class="dep-bilingual"><strong>Hindi:</strong> Local XAMPP par changes karein → Git me commit karein → GitHub par push karein → GitHub Actions apne aap sirf badli hui files InfinityFree <code>htdocs/</code> me FTPS se upload kar dega. FileZilla se ek-ek file upload karne ki zaroorat nahi!</div>
        <?= $cmdBlock('git status') ?>
        <?= $cmdBlock('git add .') ?>
        <?= $cmdBlock('git commit -m "Describe your website update"') ?>
        <?= $cmdBlock('git push origin main') ?>

        <h3>2. Manual vs Automatic Deployment</h3>
        <ul>
            <li><strong>Automatic (Recommended):</strong> Every push to <code>main</code> triggers <code>.github/workflows/deploy.yml</code>, lints all PHP files, and uploads changed files via FTPS.</li>
            <li><strong>Manual CMD Script:</strong> Run <code>scripts\deploy.bat</code> — verifies branch &amp; clean state, lints PHP, saves a local <code>.tar.gz</code> backup, and pushes safely without force-push.</li>
            <li><strong>Manual Admin Panel FTP:</strong> Use Page 7 (Preview &amp; Comparison) when local <code>config/deploy.local.php</code> is configured.</li>
        </ul>

        <h3>3. Troubleshooting (समस्या समाधान)</h3>
        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>Issue</th><th>Cause &amp; Fix (English / Hindi)</th></tr></thead>
                <tbody>
                    <tr><td><strong>FTP Login Failed</strong></td><td>Verify <code>FTP_HOST</code> (e.g. <code>ftpupload.net</code>), <code>FTP_USERNAME</code>, and vPanel password in GitHub Secrets. Try changing <code>protocol: ftp</code> in <code>deploy.yml</code> if FTPS handshake fails.</td></tr>
                    <tr><td><strong>Wrong Remote Directory</strong></td><td>Files landed outside web root. Check InfinityFree File Manager and set <code>FTP_TARGET_DIR</code> to <code>/htdocs/</code> or <code>/yourdomain.com/htdocs/</code> (with trailing slash).</td></tr>
                    <tr><td><strong>Git Authentication Error</strong></td><td>GitHub stopped accepting account passwords. Use a Fine-grained Personal Access Token (PAT) via Windows Credential Manager or SSH key.</td></tr>
                    <tr><td><strong>Deployment Workflow Failed</strong></td><td>Check <strong>GitHub → Actions</strong> logs. If <code>php -l</code> failed, fix the PHP syntax error locally, commit, and push again — broken PHP was never uploaded!</td></tr>
                    <tr><td><strong>Database Connection Error (503)</strong></td><td>Create private <code>config/production.php</code> (or <code>../freemilan-private/production.php</code>) on InfinityFree with real <code>DB_PASS</code>. Local <code>config/local.php</code> is ignored automatically online.</td></tr>
                    <tr><td><strong>Missing File / 404 Error</strong></td><td>Ensure the file is not listed in <code>.gitignore</code> or <code>deploy.yml</code> exclusions, then re-commit and push.</td></tr>
                </tbody>
            </table>
        </div>

        <h3>4. Rollback Instructions (पिछले वर्ज़न पर वापस जाएँ)</h3>
        <div class="dep-bilingual"><strong>Hindi:</strong> Kisi update se issue aaye to Git se safe revert karein (<code>git revert HEAD</code>) aur push karein — GitHub Actions purana working code live kar dega. Local backup archive se Page 6 par bhi rollback kar sakte hain.</div>
        <?= $cmdBlock('git log --oneline -5') ?>
        <?= $cmdBlock('git revert HEAD') ?>
        <?= $cmdBlock('git push origin main') ?>

        <h3>5. Security Best Practices</h3>
        <ul>
            <li>Never commit <code>config/local.php</code>, <code>config/production.php</code>, <code>config/deploy.local.php</code>, <code>.env</code>, backups, or tokens to GitHub.</li>
            <li>Keep your GitHub repository <strong>Private</strong>.</li>
            <li>Use <code>FTPS</code> and GitHub Encrypted Secrets for all hosting credentials.</li>
            <li>Never enable automatic deletion of remote files without confirming the preview list.</li>
            <li>Never force-push (<code>git push --force</code>) to <code>main</code>.</li>
        </ul>
    </div>
</div>
