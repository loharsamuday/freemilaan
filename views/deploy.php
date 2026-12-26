<?php
declare(strict_types=1);
require_admin();
require_once __DIR__ . '/../app/deployment_manager.php';

$depManager = new DeploymentManager($pdo);
$depSections = [
    'quick-setup' => ['num' => '★', 'label' => 'Easy Setup (No CMD)'],
    'dashboard' => ['num' => '1', 'label' => 'Deployment Dashboard'],
    'git-setup' => ['num' => '2', 'label' => 'Git Setup Guide'],
    'local-testing' => ['num' => '3', 'label' => 'Local Website Testing'],
    'github-setup' => ['num' => '4', 'label' => 'GitHub Connection'],
    'ftp-setup' => ['num' => '5', 'label' => 'InfinityFree FTP Setup'],
    'auto-deploy' => ['num' => '6', 'label' => 'Auto Deployment'],
    'preview' => ['num' => '7', 'label' => 'Preview & Comparison'],
    'database-config' => ['num' => '8', 'label' => 'Database & Config'],
    'verification' => ['num' => '9', 'label' => 'Deployment Verification'],
    'docs' => ['num' => '10', 'label' => 'Documentation (EN/HI)'],
];
$rawSection = $_GET['section'] ?? 'dashboard';
$depSection = (is_string($rawSection) && isset($depSections[$rawSection])) ? $rawSection : 'dashboard';

$depIsLocal = $depManager->isLocalHostAllowed();
$depGit = $depManager->getGitStatus();
$depCfg = $depManager->getPublicDeployConfig();
$depLastDeploy = $depManager->getLastDeployedRecord();
$depPending = $depManager->getPendingChanges();
$depHistory = $depManager->getDeploymentHistory(20);
$depBackups = $depManager->listReleaseBackups();
?>
<div class="dbm-wrap" id="dep-app" data-csrf="<?= e(csrf_token()) ?>" data-api="deploy_api.php">
    <section class="page-heading dbm-header">
        <div>
            <span class="eyebrow">Administrator · Git &amp; DevOps Suite</span>
            <h1>Git Deployment &amp; Website Manager</h1>
            <p>Local XAMPP → Git → GitHub → GitHub Actions FTPS → InfinityFree. <?php if (!$depIsLocal): ?><span class="dbm-badge dbm-badge-info">Running on Live Server (local Git actions disabled)</span><?php else: ?><span class="dbm-badge dbm-badge-success">Local XAMPP Environment</span><?php endif; ?></p>
        </div>
        <div class="dbm-header-actions">
            <a class="dbm-btn dbm-btn-outline" href="?page=admin">← Moderation</a>
            <a class="dbm-btn dbm-btn-outline" href="?page=db-manager">Database Manager</a>
        </div>
    </section>

    <div id="dep-flash"></div>

    <div class="dep-layout">
        <nav class="dep-sidebar" aria-label="Deployment pages">
            <?php foreach ($depSections as $slug => $meta): ?>
                <a href="?page=deploy&amp;section=<?= e($slug) ?>" class="<?= $depSection === $slug ? 'is-active' : '' ?>"<?= $depSection === $slug ? ' aria-current="page"' : '' ?>>
                    <span class="dep-step-num"><?= e($meta['num']) ?></span>
                    <span><?= e($meta['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div>
            <?php require __DIR__ . '/deploy/' . $depSection . '.php'; ?>
        </div>
    </div>
</div>
