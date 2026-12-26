<?php
declare(strict_types=1);
$counts = $depPending['counts'];
$latestBackup = $depBackups[0]['file_name'] ?? null;
?>
<div class="dbm-grid-4">
    <article class="dbm-stat">
        <span class="dbm-stat-label">Git Repository</span>
        <span class="dbm-stat-value"><?= $depGit['initialized'] ? 'Initialized' : 'Not Ready' ?></span>
        <span class="dbm-stat-sub"><?= $depGit['initialized'] ? ('Branch: ' . e($depGit['branch'] ?? '—')) : 'See Page 2: Git Setup Guide' ?></span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">Current Local Commit</span>
        <span class="dbm-stat-value dbm-mono"><?= e($depGit['current_commit']['short'] ?? 'None') ?></span>
        <span class="dbm-stat-sub"><?= e($depGit['current_commit']['message'] ?? 'No commits yet') ?></span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">Last Deployed Commit</span>
        <span class="dbm-stat-value dbm-mono"><?= e($depLastDeploy && !empty($depLastDeploy['commit_sha']) ? substr($depLastDeploy['commit_sha'], 0, 7) : 'Never') ?></span>
        <span class="dbm-stat-sub"><?= e($depLastDeploy['created_at'] ?? 'No deployments recorded') ?></span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">Last Deployment Status</span>
        <span class="dbm-stat-value"><?= $depLastDeploy ? e(ucfirst($depLastDeploy['status'])) : 'None' ?></span>
        <span class="dbm-stat-sub"><?= e($depLastDeploy['summary'] ?? 'Not deployed yet') ?></span>
    </article>
</div>

<div class="dbm-grid-4">
    <article class="dbm-stat">
        <span class="dbm-stat-label">Pending Changes</span>
        <span class="dbm-stat-value"><?= (int) $counts['pending'] ?></span>
        <span class="dbm-stat-sub"><?= $depPending['source_mode'] === 'git' ? 'Detected via Git' : ($depPending['source_mode'] === 'filesystem_scan' ? 'Filesystem scan (Git not init)' : 'Unavailable online') ?></span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">New Files</span>
        <span class="dbm-stat-value"><?= (int) $counts['added'] ?></span>
        <span class="dbm-stat-sub">Ready to upload</span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">Modified Files</span>
        <span class="dbm-stat-value"><?= (int) $counts['modified'] ?></span>
        <span class="dbm-stat-sub">Changed locally</span>
    </article>
    <article class="dbm-stat">
        <span class="dbm-stat-label">Deleted Files</span>
        <span class="dbm-stat-value"><?= (int) $counts['deleted'] ?></span>
        <span class="dbm-stat-sub">Opt-in delete only</span>
    </article>
</div>

<div class="dbm-grid-2">
    <div class="dbm-card">
        <div class="dbm-card-header"><h2>Project &amp; Connection Status</h2></div>
        <div class="dbm-card-body">
            <p><strong>Local Project Path:</strong> <span class="dbm-mono"><?= e($depManager->getProjectRoot()) ?></span></p>
            <p><strong>Git CLI:</strong> <span class="dbm-badge <?= $depGit['available'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depGit['available'] ? e($depGit['git_version'] ?? 'Available') : 'Unavailable' ?></span></p>
            <p><strong>GitHub Remote (origin):</strong> <span class="dbm-badge <?= $depGit['remote_connected'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depGit['remote_connected'] ? 'Configured' : 'Not configured' ?></span><?php if ($depGit['remote_url']): ?><br><span class="dbm-mono dbm-muted"><?= e($depGit['remote_url']) ?></span><?php endif; ?></p>
            <p><strong>InfinityFree FTP Config:</strong> <span class="dbm-badge <?= $depCfg['ftp_configured'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depCfg['ftp_configured'] ? 'Configured (' . e($depCfg['ftp_protocol']) . ')' : 'Not configured' ?></span></p>
            <p><strong>Target Directory:</strong> <span class="dbm-mono"><?= e($depCfg['ftp_target_dir'] ?: 'Not set (configure in deploy.local.php & GitHub Secrets)') ?></span></p>
            <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-top:0.85rem;">
                <?php if ($depIsLocal): ?>
                    <button type="button" class="dbm-btn dbm-btn-outline dbm-btn-sm" data-dep-action="test-ftp">Test FTP Connection</button>
                    <button type="button" class="dbm-btn dbm-btn-outline dbm-btn-sm" data-dep-action="create-backup">Create Release Backup</button>
                <?php endif; ?>
            </div>
            <div id="dep-ftp-result" style="margin-top:0.75rem;"></div>
        </div>
    </div>

    <div class="dbm-card">
        <div class="dbm-card-header"><h2>Quick Actions</h2></div>
        <div class="dbm-card-body">
            <div class="dep-flow">
                <span class="dep-flow-node">XAMPP</span><span class="dep-flow-arrow">→</span>
                <span class="dep-flow-node">Git</span><span class="dep-flow-arrow">→</span>
                <span class="dep-flow-node">GitHub</span><span class="dep-flow-arrow">→</span>
                <span class="dep-flow-node">Actions FTPS</span><span class="dep-flow-arrow">→</span>
                <span class="dep-flow-node">InfinityFree</span>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:0.6rem;margin-top:1rem;">
                <a class="dbm-btn dbm-btn-success" href="?page=deploy&amp;section=quick-setup">★ Easy Setup &amp; Login (No CMD)</a>
                <a class="dbm-btn dbm-btn-primary" href="?page=deploy&amp;section=preview">Preview &amp; Deploy All Updated Files</a>
                <a class="dbm-btn dbm-btn-outline" href="?page=deploy&amp;section=auto-deploy">Auto Deploy (Git Push)</a>
                <?php if ($depIsLocal && $latestBackup): ?>
                    <button type="button" class="dbm-btn dbm-btn-danger-outline" data-dep-rollback="<?= e($latestBackup) ?>" data-ftp="0">Rollback Local to Latest Backup</button>
                <?php else: ?>
                    <button type="button" class="dbm-btn dbm-btn-outline" disabled title="Create a release backup first">Rollback to Previous Version</button>
                <?php endif; ?>
            </div>
            <?php if (!$depGit['initialized'] && !empty($depGit['reason'])): ?>
                <div class="dbm-alert dbm-alert-warning" style="margin-top:0.85rem;"><?= e($depGit['reason']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="dbm-card">
    <div class="dbm-card-header"><h2>Deployment History</h2></div>
    <div class="dbm-card-body">
        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>ID</th><th>Method</th><th>Commit</th><th>Status</th><th>Summary</th><th>Uploaded</th><th>Actor / Time</th></tr></thead>
                <tbody>
                <?php if ($depHistory): foreach ($depHistory as $h): ?>
                    <tr>
                        <td>#<?= (int) $h['id'] ?></td>
                        <td><span class="dbm-badge dbm-badge-secondary"><?= e($h['method']) ?></span></td>
                        <td class="dbm-mono"><?= e(!empty($h['commit_sha']) ? substr($h['commit_sha'], 0, 7) : '—') ?></td>
                        <td><span class="dbm-badge <?= $h['status'] === 'success' ? 'dbm-badge-success' : ($h['status'] === 'failed' ? 'dbm-badge-danger' : 'dbm-badge-warning') ?>"><?= e($h['status']) ?></span></td>
                        <td><?= e($h['summary']) ?><?php if (!empty($h['error_message'])): ?><br><span class="dbm-muted"><?= e($h['error_message']) ?></span><?php endif; ?></td>
                        <td><?= (int) $h['files_uploaded'] ?></td>
                        <td><?= e($h['executed_by_name']) ?><br><span class="dbm-muted"><?= e($h['created_at']) ?></span></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="dbm-muted">No deployments recorded yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
