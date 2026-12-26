<?php
declare(strict_types=1);
$localReport = $depManager->runLocalDiagnostics();
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 3: Local Website Testing &amp; Diagnostics</h2>
        <?php if ($depIsLocal): ?>
            <button type="button" class="dbm-btn dbm-btn-primary dbm-btn-sm" id="dep-btn-run-local-tests">Re-run Local Tests</button>
        <?php endif; ?>
    </div>
    <div class="dbm-card-body">
        <?php if (!$depIsLocal): ?>
            <div class="dbm-alert dbm-alert-warning">Local diagnostics are disabled on the live hosting server for security. Use <a href="?page=deploy&amp;section=verification">Page 9: Deployment Verification</a> instead.</div>
        <?php else: ?>
            <p class="dbm-muted">Real live checks of your XAMPP environment, PHP, MySQL, schema, Git repo, config, and upload permissions.</p>
        <?php endif; ?>
        <div class="dbm-table-wrap">
            <table class="dbm-table">
                <thead><tr><th>Check</th><th>Status</th><th>Details</th></tr></thead>
                <tbody id="dep-local-tests-body">
                <?php foreach ($localReport['checks'] as $chk):
                    $cls = $chk['status'] === 'PASS' ? 'dep-status-pass' : ($chk['status'] === 'FAIL' ? 'dep-status-fail' : 'dep-status-warning');
                ?>
                    <tr>
                        <td><strong><?= e($chk['name']) ?></strong></td>
                        <td><span class="dbm-badge <?= $cls ?>"><?= e($chk['status']) ?></span></td>
                        <td><?= e($chk['detail']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
