<?php
$count = static function (PDO $pdo, string $sql): int {
    return (int) $pdo->query($sql)->fetchColumn();
};
$filterErrors = [];
$reportStatus = admin_query_choice($_GET, 'report_status', ['open', 'reviewing', 'resolved', 'dismissed'], 'open', $filterErrors);
$reportQuery = admin_query_text($_GET, 'report_q', 100, $filterErrors);
$reportPage = admin_query_page($_GET, 'report_page', $filterErrors);
$profileStatus = admin_query_choice($_GET, 'profile_status', ['pending', 'approved', 'rejected'], 'pending', $filterErrors);
$profileQuery = admin_query_text($_GET, 'profile_q', 100, $filterErrors);
$profilePage = admin_query_page($_GET, 'profile_page', $filterErrors);
$photoStatus = admin_query_choice($_GET, 'photo_status', ['pending', 'approved', 'rejected'], 'pending', $filterErrors);
$photoQuery = admin_query_text($_GET, 'photo_q', 100, $filterErrors);
$photoPage = admin_query_page($_GET, 'photo_page', $filterErrors);
$userQuery = '';
$userStatus = 'all';
$userRole = 'all';
$userPage = 1;
if ($user['role'] === 'admin') {
    $userQuery = admin_query_text($_GET, 'user_q', 100, $filterErrors);
    $userStatus = admin_query_choice($_GET, 'user_status', ['all', 'active', 'suspended', 'deactivated'], 'all', $filterErrors);
    $userRole = admin_query_choice($_GET, 'user_role', ['all', 'user', 'moderator', 'admin'], 'all', $filterErrors);
    $userPage = admin_query_page($_GET, 'user_page', $filterErrors);
}
$logQuery = admin_query_text($_GET, 'log_q', 100, $filterErrors);
$logAction = admin_query_choice($_GET, 'log_action', ['all', 'reports', 'content', 'accounts', 'roles'], 'all', $filterErrors);
$logPage = admin_query_page($_GET, 'log_page', $filterErrors);
$pageSize = 20;

$totalUsers = $count($pdo, 'SELECT COUNT(*) FROM users');
$activeUsers = $count($pdo, "SELECT COUNT(*) FROM users WHERE status = 'active' AND role IN ('user', 'moderator')");
$suspendedUsers = $count($pdo, "SELECT COUNT(*) FROM users WHERE status = 'suspended'");
$openReports = $count($pdo, "SELECT COUNT(*) FROM abuse_reports WHERE status IN ('open','reviewing')");
$pendingProfiles = $count($pdo, "SELECT COUNT(*) FROM profiles WHERE moderation_status = 'pending'");
$pendingPhotos = $count($pdo, "SELECT COUNT(*) FROM profile_photos WHERE moderation_status = 'pending'");
$newMembers = $count($pdo, 'SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)');
$recentActions = $count($pdo, 'SELECT COUNT(*) FROM admin_moderation_actions WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)');

$likePattern = static fn(string $value): string => '%' . strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
$reportConditions = ['r.status = ?'];
$reportParams = [$reportStatus];
if ($reportQuery !== '') {
    $reportConditions[] = "(r.reason LIKE ? ESCAPE '!' OR reporter.full_name LIKE ? ESCAPE '!' OR reported.full_name LIKE ? ESCAPE '!' OR reported.email LIKE ? ESCAPE '!')";
    $pattern = $likePattern($reportQuery);
    array_push($reportParams, $pattern, $pattern, $pattern, $pattern);
}
$reportWhere = implode(' AND ', $reportConditions);
$reportResult = admin_paginated_result(
    $pdo,
    'SELECT COUNT(*) FROM abuse_reports r JOIN users reporter ON reporter.id = r.reporter_id JOIN users reported ON reported.id = r.reported_id WHERE ' . $reportWhere,
    'SELECT r.id, r.reason, r.status, r.created_at,
            reporter.full_name AS reporter_name, reported.id AS reported_user_id,
            reported.full_name AS reported_name, reported.mobile_number AS reported_mobile,
            reported.status AS reported_user_status
     FROM abuse_reports r
     JOIN users reporter ON reporter.id = r.reporter_id
     JOIN users reported ON reported.id = r.reported_id
     WHERE ' . $reportWhere . '
     ORDER BY r.created_at DESC, r.id DESC',
    $reportParams,
    $reportPage,
    $pageSize
);
$reports = $reportResult['rows'];

$profileConditions = ['p.moderation_status = ?'];
$profileParams = [$profileStatus];
if ($profileQuery !== '') {
    $profileConditions[] = "(u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR p.city LIKE ? ESCAPE '!' OR p.country LIKE ? ESCAPE '!' OR p.occupation LIKE ? ESCAPE '!' OR p.family_values LIKE ? ESCAPE '!' OR p.languages LIKE ? ESCAPE '!' OR p.partner_expectations LIKE ? ESCAPE '!' OR p.interests LIKE ? ESCAPE '!')";
    $pattern = $likePattern($profileQuery);
    array_push($profileParams, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern);
}
$profileWhere = implode(' AND ', $profileConditions);
$profileResult = admin_paginated_result(
    $pdo,
    'SELECT COUNT(*) FROM profiles p JOIN users u ON u.id = p.user_id WHERE ' . $profileWhere,
    'SELECT p.id, p.user_id, p.about_me, p.gender, p.birth_date, p.height_cm, p.marital_status,
            p.city, p.country, p.education, p.occupation, p.religion, p.community,
            p.family_type, p.family_values, p.siblings_count, p.languages, p.diet, p.smoking, p.drinking,
            p.partner_expectations, p.interests,
            p.moderation_status, p.updated_at,
            u.full_name, u.email, u.mobile_number
     FROM profiles p JOIN users u ON u.id = p.user_id
     WHERE ' . $profileWhere . '
     ORDER BY p.updated_at DESC, p.id DESC',
    $profileParams,
    $profilePage,
    $pageSize
);
$profiles = $profileResult['rows'];

$photoConditions = ['ph.moderation_status = ?'];
$photoParams = [$photoStatus];
if ($photoQuery !== '') {
    $photoConditions[] = "(u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
    $pattern = $likePattern($photoQuery);
    array_push($photoParams, $pattern, $pattern);
}
$photoWhere = implode(' AND ', $photoConditions);
$photoResult = admin_paginated_result(
    $pdo,
    'SELECT COUNT(*) FROM profile_photos ph JOIN users u ON u.id = ph.user_id JOIN profiles p ON p.user_id = ph.user_id WHERE ' . $photoWhere,
    'SELECT ph.id, ph.user_id, ph.file_size, ph.mime_type, ph.moderation_status, ph.created_at,
            u.full_name, p.moderation_status AS profile_moderation_status
     FROM profile_photos ph
     JOIN users u ON u.id = ph.user_id
     JOIN profiles p ON p.user_id = ph.user_id
     WHERE ' . $photoWhere . '
     ORDER BY ph.created_at DESC, ph.id DESC',
    $photoParams,
    $photoPage,
    $pageSize
);
$photos = $photoResult['rows'];

$users = [];
$userResult = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
if ($user['role'] === 'admin') {
    $userConditions = [];
    $userParams = [];
    if ($userStatus !== 'all') {
        $userConditions[] = 'u.status = ?';
        $userParams[] = $userStatus;
    }
    if ($userRole !== 'all') {
        $userConditions[] = 'u.role = ?';
        $userParams[] = $userRole;
    }
    if ($userQuery !== '') {
        $userConditions[] = "(u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR u.mobile_number LIKE ? ESCAPE '!')";
        $pattern = $likePattern($userQuery);
        $userParams[] = $pattern;
        $userParams[] = $pattern;
        $userParams[] = $pattern;
    }
    $userWhere = $userConditions ? ' WHERE ' . implode(' AND ', $userConditions) : '';
    $userResult = admin_paginated_result(
        $pdo,
        'SELECT COUNT(*) FROM users u' . $userWhere,
        'SELECT u.id, u.full_name, u.email, u.mobile_number, u.role, u.status, u.created_at FROM users u' . $userWhere . ' ORDER BY u.created_at DESC, u.id DESC',
        $userParams,
        $userPage,
        $pageSize
    );
    $users = $userResult['rows'];
}

$logConditions = [];
$logParams = [];
if ($logAction === 'reports') {
    $logConditions[] = "LEFT(a.action_type, 7) = 'report_'";
} elseif ($logAction === 'content') {
    $logConditions[] = "(LEFT(a.action_type, 8) = 'profile_' OR LEFT(a.action_type, 6) = 'photo_')";
} elseif ($logAction === 'accounts') {
    $logConditions[] = "a.action_type IN ('user_suspended', 'user_reactivated')";
} elseif ($logAction === 'roles') {
    $logConditions[] = "LEFT(a.action_type, 10) = 'user_role_'";
}
if ($logQuery !== '') {
    $logConditions[] = "(a.action_type LIKE ? ESCAPE '!' OR a.note LIKE ? ESCAPE '!' OR moderator.full_name LIKE ? ESCAPE '!' OR target.full_name LIKE ? ESCAPE '!')";
    $pattern = $likePattern($logQuery);
    array_push($logParams, $pattern, $pattern, $pattern, $pattern);
}
$logWhere = $logConditions ? ' WHERE ' . implode(' AND ', $logConditions) : '';
$logResult = admin_paginated_result(
    $pdo,
    'SELECT COUNT(*) FROM admin_moderation_actions a LEFT JOIN users moderator ON moderator.id = a.moderator_id LEFT JOIN users target ON target.id = a.target_user_id' . $logWhere,
    "SELECT a.action_type, a.note, a.created_at, COALESCE(moderator.full_name, 'Removed moderator') AS moderator_name, COALESCE(target.full_name, 'Removed account') AS target_name
     FROM admin_moderation_actions a
     LEFT JOIN users moderator ON moderator.id = a.moderator_id
     LEFT JOIN users target ON target.id = a.target_user_id" . $logWhere . '
     ORDER BY a.created_at DESC, a.id DESC',
    $logParams,
    $logPage,
    $pageSize
);
$logs = $logResult['rows'];

$adminPaginationUrl = static function (string $pageKey, int $page, array $filters, string $anchor): string {
    $query = array_merge(['page' => 'admin'], $filters, [$pageKey => $page]);
    return '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . $anchor;
};
?>
<section class="page-heading"><span class="eyebrow">Administration</span><h1>Community moderation.</h1><p>Review reports and member content, take proportionate action, and keep an audit trail.</p></section>
<div class="admin-subnav-wrap">
    <nav class="admin-section-nav" aria-label="Moderation sections">
        <a href="#reports">Reports <span class="admin-nav-count<?= $openReports > 0 ? ' has-items' : '' ?>"><?= $openReports ?></span></a>
        <a href="#profiles">Profiles <span class="admin-nav-count<?= $pendingProfiles > 0 ? ' has-items' : '' ?>"><?= $pendingProfiles ?></span></a>
        <a href="#photos">Photos <span class="admin-nav-count<?= $pendingPhotos > 0 ? ' has-items' : '' ?>"><?= $pendingPhotos ?></span></a>
        <?php if ($user['role'] === 'admin'): ?><a href="#users">Members and roles</a><a href="?page=db-manager">Database manager</a><a href="?page=deploy">Deployment manager</a><?php endif; ?>
        <a href="#activity">Activity log</a>
    </nav>
</div>
<?php if ($user['role'] === 'admin'):
    $dbSchemaQuick = (new DatabaseSchemaManager($pdo))->detectDatabaseSchema(false);
    $dbMissingTotal = count($dbSchemaQuick['missing_tables']) + (int) $dbSchemaQuick['missing_columns_count'];
    $autoApproveEnabled = auto_approve_new_users_enabled($pdo);
    $autoApprovePhotosEnabled = auto_approve_photos_enabled($pdo);
?>
<div class="dbm-admin-banner">
    <div>
        <strong>Database Schema · <?= e($dbSchemaQuick['database']) ?></strong>
        <span class="dbm-badge <?= $dbMissingTotal === 0 ? 'dbm-badge-success' : 'dbm-badge-warning' ?>" style="margin-left:0.4rem;">
            <?= $dbMissingTotal === 0 ? 'Up to date (v' . e($dbSchemaQuick['schema_version']) . ')' : $dbMissingTotal . ' missing item(s)' ?>
        </span>
        <p class="dbm-muted" style="margin:0.25rem 0 0;"><?= (int) $dbSchemaQuick['total_tables'] ?> tables · <?= (int) $dbSchemaQuick['total_columns'] ?> columns · Auto-init, CSV/Excel/SQL scheme upload, backup &amp; transfer.</p>
    </div>
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
        <a class="dbm-btn dbm-btn-outline dbm-btn-sm" href="?page=deploy">Git Deployment Suite</a>
        <a class="dbm-btn dbm-btn-primary dbm-btn-sm" href="?page=db-manager">Open Database Manager</a>
    </div>
</div>
<div class="admin-auto-approve-grid">
    <section class="admin-auto-approve-card" id="auto-approve" aria-labelledby="auto-approve-heading">
        <div class="admin-auto-approve-copy">
            <div class="admin-auto-approve-title">
                <h2 id="auto-approve-heading">Auto-approve new users</h2>
                <span class="status <?= $autoApproveEnabled ? 'status-approved' : 'status-deactivated' ?>"><?= $autoApproveEnabled ? 'ON' : 'OFF' ?></span>
            </div>
            <p class="muted">
                <?php if ($autoApproveEnabled): ?>
                    Newly registered users' profiles are approved automatically and stay approved on profile edits (previously rejected profiles still need review). Existing pending profiles still require manual review.
                <?php else: ?>
                    When turned ON, newly registered users' profiles are approved automatically without waiting in the pending review queue.
                <?php endif; ?>
            </p>
        </div>
        <form class="admin-auto-approve-form" method="post" action="?page=admin">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="admin_toggle_auto_approve">
            <input type="hidden" name="enabled" value="<?= $autoApproveEnabled ? '0' : '1' ?>">
            <button class="auto-approve-toggle-btn<?= $autoApproveEnabled ? ' is-on' : '' ?>" type="submit" aria-pressed="<?= $autoApproveEnabled ? 'true' : 'false' ?>">
                <span class="auto-approve-switch" aria-hidden="true"><span class="auto-approve-knob"></span></span>
                <span><?= $autoApproveEnabled ? 'Turn OFF' : 'Turn ON' ?></span>
            </button>
        </form>
    </section>
    <section class="admin-auto-approve-card" id="auto-approve-photos" aria-labelledby="auto-approve-photos-heading">
        <div class="admin-auto-approve-copy">
            <div class="admin-auto-approve-title">
                <h2 id="auto-approve-photos-heading">Auto-approve uploaded photos</h2>
                <span class="status <?= $autoApprovePhotosEnabled ? 'status-approved' : 'status-deactivated' ?>"><?= $autoApprovePhotosEnabled ? 'ON' : 'OFF' ?></span>
            </div>
            <p class="muted">
                <?php if ($autoApprovePhotosEnabled): ?>
                    Newly uploaded photos are approved automatically and visible right away. Existing pending photos still require manual review.
                <?php else: ?>
                    When turned ON, newly uploaded photos are approved automatically without waiting in the pending review queue.
                <?php endif; ?>
            </p>
        </div>
        <form class="admin-auto-approve-form" method="post" action="?page=admin">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="admin_toggle_auto_approve_photos">
            <input type="hidden" name="enabled" value="<?= $autoApprovePhotosEnabled ? '0' : '1' ?>">
            <button class="auto-approve-toggle-btn<?= $autoApprovePhotosEnabled ? ' is-on' : '' ?>" type="submit" aria-pressed="<?= $autoApprovePhotosEnabled ? 'true' : 'false' ?>">
                <span class="auto-approve-switch" aria-hidden="true"><span class="auto-approve-knob"></span></span>
                <span><?= $autoApprovePhotosEnabled ? 'Turn OFF' : 'Turn ON' ?></span>
            </button>
        </form>
    </section>
</div>
<?php endif; ?>
<section class="stats-grid admin-stats">
    <article class="stat-card"><span>Total accounts</span><strong><?= $totalUsers ?></strong></article>
    <article class="stat-card"><span>Active members</span><strong><?= $activeUsers ?></strong></article>
    <article class="stat-card"><span>Suspended accounts</span><strong><?= $suspendedUsers ?></strong></article>
    <article class="stat-card"><span>Open / reviewing reports</span><strong><?= $openReports ?></strong></article>
    <article class="stat-card"><span>Profiles pending</span><strong><?= $pendingProfiles ?></strong></article>
    <article class="stat-card"><span>Photos pending</span><strong><?= $pendingPhotos ?></strong></article>
    <article class="stat-card"><span>New members · 30 days</span><strong><?= $newMembers ?></strong></article>
    <article class="stat-card"><span>Moderation actions · 30 days</span><strong><?= $recentActions ?></strong></article>
</section>
<?php if ($filterErrors): ?><div class="notice notice-error admin-filter-errors" role="alert"><?php foreach (array_unique($filterErrors) as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div><?php endif; ?>

<section class="admin-section" id="reports">
    <div class="section-heading"><div><span class="eyebrow">Member safety</span><h2>Abuse reports</h2></div>
        <form class="admin-filter" method="get"><input type="hidden" name="page" value="admin"><label for="report-status">Status<select id="report-status" name="report_status"><?php foreach (['open', 'reviewing', 'resolved', 'dismissed'] as $status): ?><option value="<?= e($status) ?>" <?= $reportStatus === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label><label for="report-q">Search<input id="report-q" type="search" name="report_q" value="<?= e($reportQuery) ?>" maxlength="100" placeholder="Reason or member"></label><button class="button button-small" type="submit">Filter reports</button></form>
    </div>
    <p class="admin-results-summary"><?= $reportResult['total'] ?> matching reports</p>
    <?php foreach ($reports as $report): ?>
        <article class="moderation-card">
            <div class="moderation-card-heading"><div><strong>Report #<?= (int) $report['id'] ?> · <?= e($report['reported_name']) ?></strong><p>Reported by <?= e($report['reporter_name']) ?> · <?= e($report['created_at']) ?></p></div><span class="status status-<?= e($report['status']) ?>"><?= e(ucfirst($report['status'])) ?></span></div>
            <p class="moderation-content"><?= e($report['reason']) ?></p>
            <p class="muted">Reported account status: <?= e(ucfirst($report['reported_user_status'])) ?><?php if ($user['role'] === 'admin' && !empty($report['reported_mobile'])): ?> · Mobile: <a href="tel:<?= e($report['reported_mobile']) ?>"><?= e($report['reported_mobile']) ?></a><?php endif; ?></p>
            <form class="moderation-form" method="post" action="?page=admin">
                <?= csrf_field() ?><input type="hidden" name="action" value="admin_update_report"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                <label>Status<select name="status"><?php foreach (['open', 'reviewing', 'resolved', 'dismissed'] as $status): ?><option value="<?= e($status) ?>" <?= $report['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label>
                <label>Moderation note<textarea name="moderation_note" maxlength="1500" required placeholder="Record the review decision or next step"></textarea></label>
                <button class="button button-small" type="submit">Save report decision</button>
            </form>
        </article>
    <?php endforeach; ?>
    <?php if (!$reports): ?><div class="empty-state"><h2>No <?= e($reportStatus) ?> reports</h2><p>There are no reports in this status.</p></div><?php endif; ?>
    <?php if ($reportResult['pages'] > 1): ?><nav class="admin-pagination" aria-label="Report pages"><?php if ($reportResult['page'] > 1): ?><a href="<?= e($adminPaginationUrl('report_page', $reportResult['page'] - 1, ['report_status' => $reportStatus, 'report_q' => $reportQuery], '#reports')) ?>">Previous</a><?php endif; ?><span>Page <?= $reportResult['page'] ?> of <?= $reportResult['pages'] ?></span><?php if ($reportResult['page'] < $reportResult['pages']): ?><a href="<?= e($adminPaginationUrl('report_page', $reportResult['page'] + 1, ['report_status' => $reportStatus, 'report_q' => $reportQuery], '#reports')) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>

<section class="admin-section" id="profiles">
    <div class="section-heading"><div><span class="eyebrow">Profile review</span><h2>Member profiles</h2></div>
        <form class="admin-filter" method="get"><input type="hidden" name="page" value="admin"><label for="profile-status">Status<select id="profile-status" name="profile_status"><?php foreach (['pending', 'approved', 'rejected'] as $status): ?><option value="<?= e($status) ?>" <?= $profileStatus === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label><label for="profile-q">Search<input id="profile-q" type="search" name="profile_q" value="<?= e($profileQuery) ?>" maxlength="100" placeholder="Member or location"></label><button class="button button-small" type="submit">Filter profiles</button></form>
    </div>
    <p class="admin-results-summary"><?= $profileResult['total'] ?> matching profiles</p>
    <?php foreach ($profiles as $profile): ?>
        <article class="moderation-card">
            <div class="moderation-card-heading"><div><strong><?= e($profile['full_name']) ?></strong><p><?= e($profile['email']) ?><?php if ($user['role'] === 'admin' && !empty($profile['mobile_number'])): ?> · <a href="tel:<?= e($profile['mobile_number']) ?>"><?= e($profile['mobile_number']) ?></a><?php endif; ?> · <?= e(implode(', ', array_filter([$profile['city'], $profile['country']]))) ?: 'Location not shared' ?></p></div><span class="status status-<?= e($profile['moderation_status']) ?>"><?= e(ucfirst($profile['moderation_status'])) ?></span></div>
            <p class="muted"><?= e(ucfirst($profile['gender'])) ?> · <?= e($profile['birth_date']) ?><?= $profile['height_cm'] ? ' · ' . (int) $profile['height_cm'] . ' cm' : '' ?><?= $profile['marital_status'] ? ' · ' . e(ucwords(str_replace('_', ' ', $profile['marital_status']))) : '' ?></p>
            <p class="muted"><?= e(implode(' · ', array_filter([$profile['education'], $profile['occupation'], $profile['religion'], $profile['community']])) ?: 'No education, occupation, religion, or community details shared') ?></p>
            <p class="muted"><?= e(implode(' · ', array_filter([
                $profile['family_type'] ? 'Family: ' . ucfirst($profile['family_type']) : null,
                $profile['family_values'] ? 'Family values: ' . $profile['family_values'] : null,
                $profile['siblings_count'] !== null ? 'Siblings: ' . (int) $profile['siblings_count'] : null,
                $profile['languages'] ? 'Languages: ' . $profile['languages'] : null,
                $profile['diet'] ? 'Diet: ' . ucwords(str_replace('_', ' ', $profile['diet'])) : null,
                $profile['smoking'] ? 'Smoking: ' . ucfirst($profile['smoking']) : null,
                $profile['drinking'] ? 'Drinking: ' . ucfirst($profile['drinking']) : null,
            ])) ?: 'No family, language, or lifestyle details shared') ?></p>
            <p class="moderation-content"><?= e($profile['about_me'] ?? '') ?: 'No introduction provided.' ?></p>
            <?php if ($profile['interests']): ?><p class="moderation-content"><strong>Hobbies and interests</strong><br><?= nl2br(e($profile['interests'])) ?></p><?php endif; ?>
            <?php if ($profile['partner_expectations']): ?><p class="moderation-content"><strong>What they are looking for</strong><br><?= nl2br(e($profile['partner_expectations'])) ?></p><?php endif; ?>
            <form class="moderation-form" method="post" action="?page=admin">
                <?= csrf_field() ?><input type="hidden" name="action" value="admin_moderate_profile"><input type="hidden" name="profile_id" value="<?= (int) $profile['id'] ?>">
                <label>Decision<select name="moderation_status"><option value="approved" <?= $profile['moderation_status'] === 'pending' ? 'selected' : '' ?>>Approve and publish</option><option value="pending" <?= $profile['moderation_status'] !== 'pending' ? 'selected' : '' ?>>Return to pending review</option><option value="rejected">Reject and hide</option></select></label>
                <label>Moderation note<textarea name="moderation_note" maxlength="1500" required placeholder="Record the decision or requested changes"></textarea></label>
                <button class="button button-small" type="submit">Save profile decision</button>
            </form>
        </article>
    <?php endforeach; ?>
    <?php if (!$profiles): ?><div class="empty-state"><h2>No <?= e($profileStatus) ?> profiles</h2><p>There are no profiles in this status.</p></div><?php endif; ?>
    <?php if ($profileResult['pages'] > 1): ?><nav class="admin-pagination" aria-label="Profile pages"><?php if ($profileResult['page'] > 1): ?><a href="<?= e($adminPaginationUrl('profile_page', $profileResult['page'] - 1, ['profile_status' => $profileStatus, 'profile_q' => $profileQuery], '#profiles')) ?>">Previous</a><?php endif; ?><span>Page <?= $profileResult['page'] ?> of <?= $profileResult['pages'] ?></span><?php if ($profileResult['page'] < $profileResult['pages']): ?><a href="<?= e($adminPaginationUrl('profile_page', $profileResult['page'] + 1, ['profile_status' => $profileStatus, 'profile_q' => $profileQuery], '#profiles')) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>

<section class="admin-section" id="photos">
    <div class="section-heading"><div><span class="eyebrow">Photo review</span><div class="admin-heading-row"><h2>Profile photos</h2><?php if ($user['role'] === 'admin'): ?><a class="status status-<?= $autoApprovePhotosEnabled ? 'approved' : 'deactivated' ?> admin-auto-approve-pill" href="#auto-approve-photos">Auto-approve <?= $autoApprovePhotosEnabled ? 'ON' : 'OFF' ?></a><?php endif; ?></div></div>
        <form class="admin-filter" method="get"><input type="hidden" name="page" value="admin"><label for="photo-status">Status<select id="photo-status" name="photo_status"><?php foreach (['pending', 'approved', 'rejected'] as $status): ?><option value="<?= e($status) ?>" <?= $photoStatus === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label><label for="photo-q">Search<input id="photo-q" type="search" name="photo_q" value="<?= e($photoQuery) ?>" maxlength="100" placeholder="Member name or email"></label><button class="button button-small" type="submit">Filter photos</button></form>
    </div>
    <p class="admin-results-summary"><?= $photoResult['total'] ?> matching photos</p>
    <?php if ($photos): ?><div class="admin-photo-grid">
        <?php foreach ($photos as $photo): ?>
            <article class="moderation-card admin-photo-card">
                <img src="photo.php?id=<?= (int) $photo['id'] ?>" alt="Photo submitted by <?= e($photo['full_name']) ?>" loading="lazy" decoding="async">
                <div class="admin-photo-details"><div class="moderation-card-heading"><strong><?= e($photo['full_name']) ?></strong><span class="status status-<?= e($photo['moderation_status']) ?>"><?= e(ucfirst($photo['moderation_status'])) ?></span></div><p><?= e($photo['mime_type']) ?> · <?= e(format_bytes((int) $photo['file_size'])) ?> · <?= e($photo['created_at']) ?></p><p class="muted">Profile: <?= e(ucfirst($photo['profile_moderation_status'])) ?></p>
                    <form class="moderation-form" method="post" action="?page=admin">
                        <?= csrf_field() ?><input type="hidden" name="action" value="admin_moderate_photo"><input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
                        <label>Decision<select name="moderation_status"><option value="approved" <?= $photo['moderation_status'] === 'pending' ? 'selected' : '' ?>>Approve</option><option value="pending" <?= $photo['moderation_status'] !== 'pending' ? 'selected' : '' ?>>Return to pending</option><option value="rejected">Reject</option></select></label>
                        <label>Moderation note<textarea name="moderation_note" maxlength="1500" required placeholder="Record the decision"></textarea></label>
                        <button class="button button-small" type="submit">Save photo decision</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div><?php else: ?><div class="empty-state"><h2>No <?= e($photoStatus) ?> photos</h2><p>There are no photos in this status.</p></div><?php endif; ?>
    <?php if ($photoResult['pages'] > 1): ?><nav class="admin-pagination" aria-label="Photo pages"><?php if ($photoResult['page'] > 1): ?><a href="<?= e($adminPaginationUrl('photo_page', $photoResult['page'] - 1, ['photo_status' => $photoStatus, 'photo_q' => $photoQuery], '#photos')) ?>">Previous</a><?php endif; ?><span>Page <?= $photoResult['page'] ?> of <?= $photoResult['pages'] ?></span><?php if ($photoResult['page'] < $photoResult['pages']): ?><a href="<?= e($adminPaginationUrl('photo_page', $photoResult['page'] + 1, ['photo_status' => $photoStatus, 'photo_q' => $photoQuery], '#photos')) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>

<?php if ($user['role'] === 'admin'): ?>
<section class="admin-section" id="users">
    <div class="section-heading"><div><span class="eyebrow">Account safety</span><h2>Members and roles</h2></div></div>
    <form class="admin-user-filter" method="get"><input type="hidden" name="page" value="admin"><label>Search<input type="search" name="user_q" value="<?= e($userQuery) ?>" maxlength="100" placeholder="Name, email, or mobile"></label><label>Status<select name="user_status"><?php foreach (['all', 'active', 'suspended', 'deactivated'] as $status): ?><option value="<?= e($status) ?>" <?= $userStatus === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label><label>Role<select name="user_role"><?php foreach (['all', 'user', 'moderator', 'admin'] as $role): ?><option value="<?= e($role) ?>" <?= $userRole === $role ? 'selected' : '' ?>><?= e(ucfirst($role)) ?></option><?php endforeach; ?></select></label><button class="button button-small" type="submit">Search accounts</button></form>
    <p class="admin-results-summary"><?= $userResult['total'] ?> matching accounts</p>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Member</th><th>Mobile</th><th>Role</th><th>Status</th><th>Joined</th><th>Account action</th></tr></thead><tbody>
    <?php foreach ($users as $member): ?>
        <tr><td data-label="Member"><div><strong><?= e($member['full_name']) ?></strong><br><span class="muted"><?= e($member['email']) ?></span></div></td><td data-label="Mobile"><?php if (!empty($member['mobile_number'])): ?><a href="tel:<?= e($member['mobile_number']) ?>"><?= e($member['mobile_number']) ?></a><?php else: ?><span class="muted">Not provided</span><?php endif; ?></td><td data-label="Role"><span class="status status-role-<?= e($member['role']) ?>"><?= e(ucfirst($member['role'])) ?></span></td><td data-label="Status"><span class="status status-<?= e($member['status']) ?>"><?= e(ucfirst($member['status'])) ?></span></td><td data-label="Joined"><?= e($member['created_at']) ?></td><td data-label="Account action">
            <?php if (in_array($member['role'], ['user', 'moderator'], true) && (int) $member['id'] !== (int) $user['id'] && in_array($member['status'], ['active', 'suspended', 'deactivated'], true)): ?>
                <form class="user-moderation-form" method="post" action="?page=admin" data-confirm="<?= $member['status'] === 'active' ? 'Suspend this member and invalidate their sessions?' : 'Reactivate this member account?' ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="admin_update_user"><input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="status" value="<?= $member['status'] === 'active' ? 'suspended' : 'active' ?>">
                    <label class="user-note">Note<textarea name="moderation_note" maxlength="1500" required placeholder="Reason for this action"></textarea></label>
                    <button class="text-action" type="submit"><?= $member['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button>
                </form>
            <?php endif; ?>
            <?php if ((int) $member['id'] !== (int) $user['id']): ?>
                <form class="user-moderation-form" method="post" action="?page=admin" data-confirm="Change this account's role and invalidate its active sessions?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="admin_update_role"><input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>">
                    <label class="user-note">Change role<select name="role"><?php foreach (['user', 'moderator', 'admin'] as $role): ?><option value="<?= e($role) ?>" <?= $member['role'] === $role ? 'selected' : '' ?>><?= e(ucfirst($role)) ?></option><?php endforeach; ?></select></label>
                    <label class="user-note">Reason<textarea name="moderation_note" maxlength="1500" required placeholder="Reason for this role change"></textarea></label>
                    <button class="text-action" type="submit">Save role</button>
                </form>
            <?php else: ?><span class="muted">Your own role cannot be changed here.</span><?php endif; ?>
        </td></tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td class="table-empty-cell" colspan="6">No matching accounts.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($userResult['pages'] > 1): ?><nav class="admin-pagination" aria-label="Member pages"><?php if ($userResult['page'] > 1): ?><a href="<?= e($adminPaginationUrl('user_page', $userResult['page'] - 1, ['user_q' => $userQuery, 'user_status' => $userStatus, 'user_role' => $userRole], '#users')) ?>">Previous</a><?php endif; ?><span>Page <?= $userResult['page'] ?> of <?= $userResult['pages'] ?></span><?php if ($userResult['page'] < $userResult['pages']): ?><a href="<?= e($adminPaginationUrl('user_page', $userResult['page'] + 1, ['user_q' => $userQuery, 'user_status' => $userStatus, 'user_role' => $userRole], '#users')) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php endif; ?>

<section class="admin-section" id="activity">
    <div class="section-heading"><div><span class="eyebrow">Accountability</span><h2>Moderation activity</h2></div><form class="admin-filter" method="get"><input type="hidden" name="page" value="admin"><label for="log-action">Action type<select id="log-action" name="log_action"><?php foreach (['all' => 'All actions', 'reports' => 'Reports', 'content' => 'Profiles and photos', 'accounts' => 'Account status', 'roles' => 'Role changes'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $logAction === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><label for="log-q">Search<input id="log-q" type="search" name="log_q" value="<?= e($logQuery) ?>" maxlength="100" placeholder="Moderator, member, or note"></label><button class="button button-small" type="submit">Filter activity</button></form></div>
    <p class="admin-results-summary"><?= $logResult['total'] ?> matching actions</p>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Action</th><th>Member</th><th>Moderator</th><th>Note</th><th>Time</th></tr></thead><tbody>
    <?php foreach ($logs as $log): ?><tr><td data-label="Action"><?= e(ucwords(str_replace('_', ' ', $log['action_type']))) ?></td><td data-label="Member"><?= e($log['target_name'] ?? 'Removed account') ?></td><td data-label="Moderator"><?= e($log['moderator_name']) ?></td><td data-label="Note"><?= e($log['note'] ?? '') ?></td><td data-label="Time"><?= e($log['created_at']) ?></td></tr><?php endforeach; ?>
    <?php if (!$logs): ?><tr><td class="table-empty-cell" colspan="5">No moderation actions recorded yet.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($logResult['pages'] > 1): ?><nav class="admin-pagination" aria-label="Activity log pages"><?php if ($logResult['page'] > 1): ?><a href="<?= e($adminPaginationUrl('log_page', $logResult['page'] - 1, ['log_action' => $logAction, 'log_q' => $logQuery], '#activity')) ?>">Previous</a><?php endif; ?><span>Page <?= $logResult['page'] ?> of <?= $logResult['pages'] ?></span><?php if ($logResult['page'] < $logResult['pages']): ?><a href="<?= e($adminPaginationUrl('log_page', $logResult['page'] + 1, ['log_action' => $logAction, 'log_q' => $logQuery], '#activity')) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>
