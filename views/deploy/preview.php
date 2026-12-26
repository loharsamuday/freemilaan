<?php
declare(strict_types=1);
$counts = $depPending['counts'];
$allChangeRows = array_merge($depPending['added'], $depPending['modified'], $depPending['deleted']);
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 7: Deployment Preview &amp; File Comparison</h2>
        <span class="dbm-badge dbm-badge-info"><?= $depPending['source_mode'] === 'git' ? 'Git Diff' : 'Filesystem Scan' ?></span>
    </div>
    <div class="dbm-card-body">
        <?php if ($counts['conflicts'] > 0): ?>
            <div class="dbm-alert dbm-alert-danger"><strong>Merge conflicts detected:</strong> Resolve <?= (int) $counts['conflicts'] ?> conflicted file(s) before deploying: <?= e(implode(', ', $depPending['conflicts'])) ?></div>
        <?php endif; ?>

        <p class="dbm-muted">
            <strong>New:</strong> <?= (int) $counts['added'] ?> ·
            <strong>Modified:</strong> <?= (int) $counts['modified'] ?> ·
            <strong>Deleted:</strong> <?= (int) $counts['deleted'] ?> ·
            <strong>Excluded (protected):</strong> <?= (int) $counts['excluded'] ?>
        </p>

        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>Local File</th><th>Remote Path</th><th>Size</th><th>State</th><th>Action</th></tr></thead>
                <tbody>
                <?php if ($allChangeRows): foreach (array_slice($allChangeRows, 0, 250) as $row):
                    $badgeCls = $row['action'] === 'upload_new' ? 'dbm-badge-success' : ($row['action'] === 'delete_opt_in' ? 'dbm-badge-danger' : 'dbm-badge-warning');
                    $actionLabel = $row['action'] === 'upload_new' ? 'Upload (New)' : ($row['action'] === 'delete_opt_in' ? 'Delete (Opt-in Only)' : 'Upload (Overwrite)');
                ?>
                    <tr>
                        <td class="dbm-mono"><?= e($row['path']) ?></td>
                        <td class="dbm-mono dbm-muted"><?= e($row['remote_path']) ?></td>
                        <td><?= e(format_bytes((int) $row['size'])) ?></td>
                        <td><span class="dbm-badge <?= $row['committed'] ? 'dbm-badge-info' : 'dbm-badge-secondary' ?>"><?= $row['committed'] ? 'Committed' : 'Uncommitted' ?></span></td>
                        <td><span class="dbm-badge <?= $badgeCls ?>"><?= e($actionLabel) ?></span></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="5" class="dbm-muted">No pending deployable changes detected.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <details style="margin-top:1rem;">
            <summary class="dbm-muted" style="cursor:pointer;"><strong>Excluded Files &amp; Protection Rules (<?= (int) $counts['excluded'] ?> matched locally)</strong></summary>
            <p class="dbm-muted" style="margin:0.5rem 0;">Never uploaded: <span class="dbm-mono"><?= e(implode(', ', $depManager->getExcludedPatterns())) ?></span></p>
            <?php if ($depPending['excluded']): ?>
                <div class="dbm-table-wrap">
                    <table class="dbm-table">
                        <thead><tr><th>Excluded Path</th><th>Size</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($depPending['excluded'], 0, 100) as $ex): ?>
                            <tr><td class="dbm-mono"><?= e($ex['path']) ?></td><td><?= e(format_bytes((int) $ex['size'])) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </details>

        <?php if ($depIsLocal): ?>
            <hr style="border:0;border-top:1px solid #eceff1;margin:1.25rem 0;">
            <label class="dbm-checkbox-row"><input type="checkbox" id="dep-allow-delete"> Also delete removed remote files on InfinityFree (off by default for safety; protected configs and <code>uploads/</code> are never deleted)</label>
            <label class="dbm-checkbox-row"><input type="checkbox" id="dep-allow-uncommitted"> Allow uploading uncommitted preview files (recommended: commit in Git first)</label>
            <button type="button" class="dbm-btn dbm-btn-primary" id="dep-btn-deploy-now" <?= (!$depCfg['ftp_configured'] || $counts['conflicts'] > 0) ? 'disabled' : '' ?>>Confirm &amp; Deploy Updated Files via FTP</button>
            <?php if (!$depCfg['ftp_configured']): ?>
                <p class="dbm-muted" style="margin-top:0.5rem;">Configure FTP credentials first on <a href="?page=deploy&amp;section=ftp-setup">Page 5: InfinityFree FTP Setup</a> — or push to GitHub to deploy via GitHub Actions.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
