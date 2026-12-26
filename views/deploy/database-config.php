<?php
declare(strict_types=1);
$dbMgr = new DatabaseSchemaManager($pdo);
$dbSchema = $dbMgr->detectDatabaseSchema(false);
$dbInfo = $dbMgr->validateDatabaseConnection();
$dbHist = $dbMgr->getMigrationHistory(10);
$dbCfgNow = db_config();
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 8: Database &amp; Environment Configuration</h2>
        <a class="dbm-btn dbm-btn-primary dbm-btn-sm" href="?page=db-manager">Open Full Database Manager</a>
    </div>
    <div class="dbm-card-body">
        <div class="dbm-alert dbm-alert-info"><strong>Separate Local &amp; Live Configs:</strong> <code>config/database.php</code> automatically switches environments. Local <code>config/local.php</code> is never uploaded and is ignored on InfinityFree even if present. Live passwords stay exclusively in private <code>production.php</code> (outside Git) and are never displayed here.</div>

        <div class="dbm-grid-2">
            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header"><h3>Active Environment (<?= e($dbCfgNow['env']) ?>)</h3></div>
                <div class="dbm-card-body">
                    <p><strong>APP_ENV:</strong> <span class="dbm-mono"><?= e(defined('APP_ENV') ? APP_ENV : '—') ?></span></p>
                    <p><strong>DB Host:</strong> <span class="dbm-mono"><?= e($dbCfgNow['host']) ?>:<?= (int) $dbCfgNow['port'] ?></span></p>
                    <p><strong>DB Name:</strong> <span class="dbm-mono"><?= e($dbCfgNow['name']) ?></span></p>
                    <p><strong>DB User:</strong> <span class="dbm-mono"><?= e($dbCfgNow['user']) ?></span></p>
                    <p><strong>DB Password:</strong> <span class="dbm-badge dbm-badge-secondary">Hidden (never exposed)</span></p>
                    <p><strong>MySQL Version:</strong> <?= e($dbInfo['mysql_version'] ?? '—') ?></p>
                </div>
            </div>
            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header"><h3>Schema Health</h3></div>
                <div class="dbm-card-body">
                    <p><strong>Schema Version:</strong> <span class="dbm-badge <?= $dbSchema['up_to_date'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= e($dbSchema['schema_version']) ?> (expected <?= e($dbSchema['expected_version']) ?>)</span></p>
                    <p><strong>Tables:</strong> <?= (int) $dbSchema['total_tables'] ?> · <strong>Columns:</strong> <?= (int) $dbSchema['total_columns'] ?></p>
                    <p><strong>Missing Tables:</strong> <?= count($dbSchema['missing_tables']) ?><?php if ($dbSchema['missing_tables']): ?> (<?= e(implode(', ', $dbSchema['missing_tables'])) ?>)<?php endif; ?></p>
                    <p><strong>Missing Columns:</strong> <?= (int) $dbSchema['missing_columns_count'] ?></p>
                    <p class="dbm-muted">Online InfinityFree defaults configured in <code>config/database.php</code>: <code>sql307.infinityfree.com:3306</code> · user <code>if0_43782354</code> · DB <code>if0_43782354_freemilaan</code> (password from private <code>production.php</code>).</p>
                </div>
            </div>
        </div>

        <h3 style="margin-top:1.25rem;">Recent Database Migrations</h3>
        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>ID</th><th>Source</th><th>Status</th><th>Summary</th><th>Time</th></tr></thead>
                <tbody>
                <?php if ($dbHist): foreach ($dbHist as $m): ?>
                    <tr>
                        <td>#<?= (int) $m['id'] ?></td>
                        <td><span class="dbm-badge dbm-badge-secondary"><?= e($m['source_type']) ?></span></td>
                        <td><span class="dbm-badge <?= $m['status'] === 'applied' ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= e($m['status']) ?></span></td>
                        <td><?= e($m['summary']) ?></td>
                        <td><?= e($m['created_at']) ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="5" class="dbm-muted">No migrations recorded yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
