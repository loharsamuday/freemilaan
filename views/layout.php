<?php
declare(strict_types=1);
$pageTitles = [
    'how-it-works' => 'How it works',
    'forgot-password' => 'Forgot password',
    'reset-password' => 'Reset password',
    'view-profile' => 'Member profile',
    'faq' => 'FAQ',
    'privacy' => 'Privacy notice',
    'terms' => 'Terms of use',
    'db-manager' => 'Database manager',
    'deploy' => 'Deployment manager',
];
$title = ($pageTitles[$page] ?? ucwords(str_replace('-', ' ', $page))) . ' | ' . APP_NAME;
$isModerator = $user && in_array($user['role'], ['admin', 'moderator'], true);
$isAdmin = $user && $user['role'] === 'admin';
$accountPages = ['profile', 'preferences', 'saved', 'blocked', 'settings'];
$isAccountPage = in_array($page, $accountPages, true);
$navLinkAttrs = static function (string ...$pages) use ($page): string {
    return in_array($page, $pages, true) ? ' class="active" aria-current="page"' : '';
};
$userRoleLabel = $user ? ucfirst((string) $user['role']) : '';
$userInitial = $user && !empty($user['full_name']) ? mb_strtoupper(mb_substr(trim((string) $user['full_name']), 0, 1)) : 'A';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="description" content="Meet someone who shares your hopes. Meaningful matrimonial connections, with essential features free for everyone.">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <?php if (in_array($page, ['admin', 'db-manager', 'deploy'], true)): ?>
        <link rel="stylesheet" href="assets/css/db-manager.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/db-manager.css') ?>">
    <?php endif; ?>
    <?php if ($page === 'deploy'): ?>
        <link rel="stylesheet" href="assets/css/deploy.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/deploy.css') ?>">
    <?php endif; ?>
</head>
<body id="top"<?= in_array($page, ['admin', 'db-manager', 'deploy'], true) ? ' class="page-admin"' : '' ?>>
<header class="site-header">
    <div class="site-header-inner">
        <a class="brand" href="?page=home"><span class="brand-mark">f</span><span>FreeMilaan</span></a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-nav" aria-label="Toggle navigation menu">
            <span class="menu-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
            <span class="menu-toggle-label">Menu</span>
        </button>
        <nav id="primary-nav" class="primary-nav" aria-label="Primary navigation">
            <?php if ($user): ?>
                <div class="nav-links">
                    <a href="?page=search"<?= $navLinkAttrs('search', 'view-profile') ?>>Discover</a>
                    <a href="?page=dashboard"<?= $navLinkAttrs('dashboard') ?>>Dashboard</a>
                    <a href="?page=matches"<?= $navLinkAttrs('matches') ?>>Matches</a>
                    <a href="?page=interests"<?= $navLinkAttrs('interests') ?>>Interests</a>
                    <a href="?page=messages"<?= $navLinkAttrs('messages') ?>>Messages</a>
                    <?php if ($isModerator): ?>
                        <a href="?page=admin" class="nav-admin-link<?= $page === 'admin' ? ' active' : '' ?>"<?= $page === 'admin' ? ' aria-current="page"' : '' ?>>Moderation</a>
                    <?php endif; ?>
                </div>
                <div class="nav-dropdown">
                    <button class="nav-dropdown-toggle<?= $isAccountPage ? ' active' : '' ?>" type="button" aria-expanded="false" aria-controls="account-menu">
                        <span class="nav-avatar" aria-hidden="true"><?= e($userInitial) ?></span>
                        <span class="nav-dropdown-label">Account</span>
                        <span class="nav-chevron" aria-hidden="true">▾</span>
                    </button>
                    <div id="account-menu" class="nav-dropdown-menu" aria-label="Account navigation">
                        <div class="nav-user-summary">
                            <strong><?= e($user['full_name'] ?? 'Member') ?></strong>
                            <span><?= e($userRoleLabel) ?></span>
                        </div>
                        <a href="?page=profile"<?= $navLinkAttrs('profile') ?>>My profile</a>
                        <a href="?page=preferences"<?= $navLinkAttrs('preferences') ?>>Preferences</a>
                        <a href="?page=saved"<?= $navLinkAttrs('saved') ?>>Saved profiles</a>
                        <a href="?page=blocked"<?= $navLinkAttrs('blocked') ?>>Blocked accounts</a>
                        <a href="?page=settings"<?= $navLinkAttrs('settings') ?>>Settings</a>
                        <?php if ($isAdmin): ?><a href="?page=db-manager"<?= $navLinkAttrs('db-manager') ?>>Database manager</a><a href="?page=deploy"<?= $navLinkAttrs('deploy') ?>>Deployment manager</a><?php endif; ?>
                        <hr class="nav-dropdown-divider">
                        <form method="post" class="nav-logout-form"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="nav-logout-button" type="submit">Sign out</button></form>
                    </div>
                </div>
            <?php else: ?>
                <div class="nav-links nav-links-guest">
                    <a href="?page=search"<?= $navLinkAttrs('search') ?>>Discover</a>
                    <a href="?page=login"<?= $navLinkAttrs('login') ?>>Sign in</a>
                    <a class="button button-small" href="?page=register">Join for free</a>
                </div>
            <?php endif; ?>
        </nav>
    </div>
</header>
<div class="nav-backdrop" hidden></div>
<main>
    <?php if ($message): ?>
        <div class="notice notice-<?= e($message['type']) ?>" role="status"><?= e($message['message']) ?></div>
    <?php endif; ?>
    <?php require __DIR__ . '/' . $page . '.php'; ?>
</main>
<footer class="site-footer">
    <div class="site-footer-inner">
        <div class="footer-main">
            <div class="footer-brand">
                <a class="brand" href="?page=home"><span class="brand-mark">f</span><span>FreeMilaan</span></a>
                <p>Thoughtful connections. No paywalls on the essentials.</p>
            </div>
            <nav class="public-links footer-nav-groups" aria-label="Footer navigation">
                <div class="footer-nav-group">
                    <h3>Explore</h3>
                    <ul>
                        <li><a href="?page=about">About</a></li>
                        <li><a href="?page=how-it-works">How it works</a></li>
                        <li><a href="?page=safety">Safety</a></li>
                        <li><a href="?page=faq">FAQ</a></li>
                    </ul>
                </div>
                <div class="footer-nav-group">
                    <h3>Support &amp; legal</h3>
                    <ul>
                        <li><a href="?page=contact">Contact</a></li>
                        <li><a href="?page=privacy">Privacy</a></li>
                        <li><a href="?page=terms">Terms</a></li>
                    </ul>
                </div>
                <?php if ($user): ?>
                    <div class="footer-nav-group">
                        <h3>Workspace</h3>
                        <ul>
                            <li><a href="?page=dashboard">Dashboard</a></li>
                            <li><a href="?page=search">Discover</a></li>
                            <li><a href="?page=messages">Messages</a></li>
                            <?php if ($isModerator): ?><li><a href="?page=admin">Moderation</a></li><?php endif; ?>
                            <?php if ($isAdmin): ?><li><a href="?page=db-manager">Database manager</a></li><li><a href="?page=deploy">Deployment manager</a></li><?php endif; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </nav>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> FreeMilaan. All rights reserved.</span>
            <a class="back-to-top" href="#top">Back to top <span aria-hidden="true">↑</span></a>
        </div>
    </div>
</footer>
<script src="assets/js/app.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/app.js') ?>" defer></script>
<?php if ($page === 'db-manager'): ?>
<script src="assets/js/db-manager.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/db-manager.js') ?>" defer></script>
<?php endif; ?>
<?php if ($page === 'deploy'): ?>
<script src="assets/js/deploy.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/deploy.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>
