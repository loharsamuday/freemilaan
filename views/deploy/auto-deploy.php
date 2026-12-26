<?php
declare(strict_types=1);
$cmdBlock = static function (string $cmd): string {
    return '<div class="dep-cmd-block"><code>' . e($cmd) . '</code><button type="button" class="dep-copy-btn" data-copy="' . e($cmd) . '">Copy</button></div>';
};
?>
<div class="dbm-card">
    <div class="dbm-card-header"><h2>Page 6: Auto Deployment Workflow</h2></div>
    <div class="dbm-card-body">
        <div class="dep-flow">
            <span class="dep-flow-node">1. Edit in XAMPP</span><span class="dep-flow-arrow">→</span>
            <span class="dep-flow-node">2. Git Commit</span><span class="dep-flow-arrow">→</span>
            <span class="dep-flow-node">3. Push to GitHub (main)</span><span class="dep-flow-arrow">→</span>
            <span class="dep-flow-node">4. PHP Lint + Actions FTPS</span><span class="dep-flow-arrow">→</span>
            <span class="dep-flow-node">5. InfinityFree Updated</span><span class="dep-flow-arrow">→</span>
            <span class="dep-flow-node">6. Smoke Test</span>
        </div>

        <div class="dbm-grid-2" style="margin-top:1rem;">
            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header"><h3>Option A: Manual Deployment</h3></div>
                <div class="dbm-card-body">
                    <p class="dbm-muted">Push committed changes from local XAMPP to GitHub (triggers GitHub Actions automatically) or upload changed files directly via FTP after previewing.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:0.5rem;">
                        <?php if ($depIsLocal): ?>
                            <button type="button" class="dbm-btn dbm-btn-primary" data-dep-action="git-push" data-branch="<?= e($depCfg['production_branch']) ?>">Push Committed Code to GitHub</button>
                            <a class="dbm-btn dbm-btn-outline" href="?page=deploy&amp;section=preview">Preview &amp; Direct FTP Deploy</a>
                        <?php else: ?>
                            <span class="dbm-badge dbm-badge-warning">Run from local XAMPP only</span>
                        <?php endif; ?>
                    </div>
                    <p class="dbm-muted" style="margin-top:0.85rem;">Or run the automated Windows CMD script (checks branch, clean status, runs PHP lint, creates release backup, pushes safely without force-push):</p>
                    <?= $cmdBlock('scripts\deploy.bat') ?>
                </div>
            </div>

            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header"><h3>Option B: Automatic GitHub Actions</h3></div>
                <div class="dbm-card-body">
                    <p class="dbm-muted">Workflow file installed at <span class="dbm-mono">.github/workflows/deploy.yml</span>.</p>
                    <ol class="dbm-muted">
                        <li>Every <code>git push origin main</code> automatically runs PHP syntax lint across all PHP files.</li>
                        <li>Only if lint passes, <code>SamKirkland/FTP-Deploy-Action</code> uploads changed/added files via FTPS using your encrypted GitHub Secrets.</li>
                        <li><code>dangerous-clean-slate: false</code> protects existing live files, uploads, and <code>config/production.php</code>.</li>
                        <li>You can also trigger a manual run or dry-run under <strong>GitHub → Actions → Deploy FreeMilaan to InfinityFree → Run workflow</strong>.</li>
                    </ol>
                </div>
            </div>
        </div>

        <div id="dep-auto-output" style="margin-top:1rem;"></div>

        <div class="dbm-card" style="margin-top:1.25rem;margin-bottom:0;">
            <div class="dbm-card-header"><h3>Local Release Backups &amp; Rollback</h3></div>
            <div class="dbm-card-body">
                <div class="dbm-table-wrap">
                    <table class="dbm-table">
                        <thead><tr><th>Archive File</th><th>Size</th><th>Created (UTC)</th><th>Rollback</th></tr></thead>
                        <tbody>
                        <?php if ($depBackups): foreach ($depBackups as $b): ?>
                            <tr>
                                <td class="dbm-mono"><?= e($b['file_name']) ?></td>
                                <td><?= e(format_bytes((int) $b['size'])) ?></td>
                                <td><?= e($b['created_at']) ?></td>
                                <td>
                                    <?php if ($depIsLocal): ?>
                                        <button type="button" class="dbm-btn dbm-btn-sm dbm-btn-outline" data-dep-rollback="<?= e($b['file_name']) ?>" data-ftp="0">Restore Local</button>
                                        <button type="button" class="dbm-btn dbm-btn-sm dbm-btn-danger-outline" data-dep-rollback="<?= e($b['file_name']) ?>" data-ftp="1">Push Rollback to FTP</button>
                                    <?php else: ?><span class="dbm-muted">Local only</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="4" class="dbm-muted">No release backups yet. Click "Create Release Backup" on the Dashboard or run <code>scripts\deploy.bat</code>.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
