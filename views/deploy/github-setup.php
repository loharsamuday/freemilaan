<?php
declare(strict_types=1);
$cmdBlock = static function (string $cmd): string {
    return '<div class="dep-cmd-block"><code>' . e($cmd) . '</code><button type="button" class="dep-copy-btn" data-copy="' . e($cmd) . '">Copy</button></div>';
};
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 4: GitHub Connection Setup</h2>
        <a class="dbm-btn dbm-btn-success dbm-btn-sm" href="?page=deploy&amp;section=quick-setup">★ Easy Setup Form (No CMD)</a>
    </div>
    <div class="dbm-card-body">
        <div class="dbm-alert dbm-alert-info"><strong>Security rule:</strong> Never store GitHub passwords or Personal Access Tokens (PATs) inside PHP files, MySQL tables, or Git commits. Use Windows Credential Manager or SSH keys.</div>

        <h3>Current Connection Status</h3>
        <p><strong>Remote URL (origin):</strong> <span class="dbm-mono"><?= e($depGit['remote_url'] ?? 'Not connected yet') ?></span></p>
        <p><strong>Configured Branch:</strong> <span class="dbm-mono"><?= e($depCfg['production_branch']) ?></span></p>

        <h3>Option A: HTTPS + Personal Access Token (Recommended for Windows Beginners)</h3>
        <ol>
            <li>Go to <strong>GitHub → Settings → Developer settings → Personal access tokens → Fine-grained tokens</strong>.</li>
            <li>Grant <strong>Contents (Read &amp; Write)</strong> and <strong>Workflows (Read &amp; Write)</strong> access only to your FreeMilaan repository (works with private repos!).</li>
            <li>When running <code>git push -u origin main</code>, Windows Git Credential Manager will prompt for login in the browser or accept your PAT securely — never paste the token into the repo URL.</li>
        </ol>
        <?= $cmdBlock('git remote add origin https://github.com/YOUR-USERNAME/YOUR-REPO.git') ?>
        <?= $cmdBlock('git remote -v') ?>
        <?= $cmdBlock('git push -u origin main') ?>

        <h3>Option B: SSH Authentication (Key-Based)</h3>
        <p class="dbm-muted">HTTPS works behind corporate proxies and uses Windows Credential Manager easily. SSH avoids typing tokens repeatedly by using a public/private key pair.</p>
        <?= $cmdBlock('ssh-keygen -t ed25519 -C "your-email@example.com"') ?>
        <?= $cmdBlock('type %USERPROFILE%\.ssh\id_ed25519.pub') ?>
        <p class="dbm-muted">Paste the printed public key into <strong>GitHub → Settings → SSH and GPG keys</strong>, then:</p>
        <?= $cmdBlock('git remote set-url origin git@github.com:YOUR-USERNAME/YOUR-REPO.git') ?>
        <?= $cmdBlock('ssh -T git@github.com') ?>

        <h3>Verify Pull &amp; Push Connection</h3>
        <?= $cmdBlock('git ls-remote origin') ?>
        <?= $cmdBlock('git pull origin main') ?>
    </div>
</div>
