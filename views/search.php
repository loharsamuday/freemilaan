<?php
require_once __DIR__ . '/../app/search.php';

$viewer = require_login();
$search = profile_search_filters_from_query($_GET);
$filters = $search['filters'];
$filterValues = $search['values'];
$searchErrors = $search['errors'];
$profiles = [];
$totalResults = 0;
$pageSize = 12;
$currentPage = 1;
$totalPages = 1;

if (!$searchErrors) {
    $conditions = [
        'u.id <> ?',
        "u.status = 'active'",
        "p.visibility = 'visible'",
        "p.moderation_status = 'approved'",
        'NOT EXISTS (SELECT 1 FROM blocked_users b WHERE (b.blocker_id = ? AND b.blocked_id = u.id) OR (b.blocker_id = u.id AND b.blocked_id = ?))',
    ];
    $params = [(int) $viewer['id'], (int) $viewer['id'], (int) $viewer['id']];
    $likePattern = static fn(string $value): string => '%' . strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

    if ($filters['q'] !== '') {
        $conditions[] = "(u.full_name LIKE ? ESCAPE '!' OR p.city LIKE ? ESCAPE '!' OR p.country LIKE ? ESCAPE '!' OR p.occupation LIKE ? ESCAPE '!')";
        $pattern = $likePattern($filters['q']);
        array_push($params, $pattern, $pattern, $pattern, $pattern);
    }

    foreach (['city' => 'p.city', 'country' => 'p.country', 'education' => 'p.education', 'occupation' => 'p.occupation'] as $filter => $column) {
        if ($filters[$filter] !== '') {
            $conditions[] = $column . " LIKE ? ESCAPE '!'";
            $params[] = $likePattern($filters[$filter]);
        }
    }

    if ($filters['gender'] !== '') {
        $conditions[] = 'p.gender = ?';
        $params[] = $filters['gender'];
    }
    if ($filters['marital_status'] !== '') {
        $conditions[] = 'p.marital_status = ?';
        $params[] = $filters['marital_status'];
    }
    if ($filters['min_age'] !== null) {
        $conditions[] = 'TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) >= ?';
        $params[] = $filters['min_age'];
    }
    if ($filters['max_age'] !== null) {
        $conditions[] = 'TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) <= ?';
        $params[] = $filters['max_age'];
    }
    if ($filters['min_height_cm'] !== null) {
        $conditions[] = 'p.height_cm >= ?';
        $params[] = $filters['min_height_cm'];
    }
    if ($filters['max_height_cm'] !== null) {
        $conditions[] = 'p.height_cm <= ?';
        $params[] = $filters['max_height_cm'];
    }

    $where = implode(' AND ', $conditions);
    $countStatement = $pdo->prepare('SELECT COUNT(*) FROM users u JOIN profiles p ON p.user_id = u.id WHERE ' . $where);
    $countStatement->execute($params);
    $totalResults = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalResults / $pageSize));
    $currentPage = min($search['result_page'], $totalPages);
    $offset = ($currentPage - 1) * $pageSize;

    $statement = $pdo->prepare(
        'SELECT u.id, u.full_name, p.city, p.country, p.education, p.occupation, p.about_me,
            (SELECT ph.id FROM profile_photos ph WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = \'approved\' LIMIT 1) AS photo_id,
            EXISTS(SELECT 1 FROM saved_profiles sp WHERE sp.user_id = ? AND sp.profile_user_id = u.id) AS is_saved
         FROM users u JOIN profiles p ON p.user_id = u.id
         WHERE ' . $where . '
         ORDER BY u.created_at DESC, u.id DESC
         LIMIT ? OFFSET ?'
    );
    $queryParams = array_merge([(int) $viewer['id']], $params, [$pageSize, $offset]);
    foreach ($queryParams as $index => $value) {
        $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->execute();
    $profiles = $statement->fetchAll();
}

$firstResult = $totalResults > 0 ? (($currentPage - 1) * $pageSize) + 1 : 0;
$lastResult = min($currentPage * $pageSize, $totalResults);
$paginationQuery = ['page' => 'search'];
foreach ($filterValues as $key => $value) {
    if ($value !== '') {
        $paginationQuery[$key] = $value;
    }
}
$paginationUrl = static function (int $page) use ($paginationQuery): string {
    $query = $paginationQuery;
    $query['result_page'] = $page;
    return '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
?>
<section class="page-heading"><span class="eyebrow">Discover</span><h1>People worth getting to know.</h1><p>Search approved public profiles by location, age, height, education, work, gender, or marital status. Religion and community remain soft compatibility indicators, not filters.</p></section>
<form class="form-card search-filter-form" method="get" action="./">
    <input type="hidden" name="page" value="search">
    <div class="search-filter-grid">
        <label>Keywords<input name="q" maxlength="100" value="<?= e($filterValues['q']) ?>" placeholder="Name, city, country, or occupation"></label>
        <label>Gender<select name="gender"><option value="">Any gender</option><?php foreach (['woman' => 'Woman', 'man' => 'Man', 'nonbinary' => 'Non-binary'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $filterValues['gender'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Minimum age<input name="min_age" type="number" min="18" max="100" value="<?= e($filterValues['min_age']) ?>"></label>
        <label>Maximum age<input name="max_age" type="number" min="18" max="100" value="<?= e($filterValues['max_age']) ?>"></label>
        <label>Minimum height <span class="hint">cm</span><input name="min_height_cm" type="number" min="120" max="230" value="<?= e($filterValues['min_height_cm']) ?>"></label>
        <label>Maximum height <span class="hint">cm</span><input name="max_height_cm" type="number" min="120" max="230" value="<?= e($filterValues['max_height_cm']) ?>"></label>
        <label>City<input name="city" maxlength="100" value="<?= e($filterValues['city']) ?>"></label>
        <label>Country<input name="country" maxlength="100" value="<?= e($filterValues['country']) ?>"></label>
        <label>Education<input name="education" maxlength="120" value="<?= e($filterValues['education']) ?>"></label>
        <label>Occupation<input name="occupation" maxlength="120" value="<?= e($filterValues['occupation']) ?>"></label>
        <label>Marital status<select name="marital_status"><option value="">Any status</option><?php foreach (['never_married' => 'Never married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'annulled' => 'Annulled'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $filterValues['marital_status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="search-filter-actions"><button class="button" type="submit">Apply filters</button><a class="button button-light" href="?page=search">Clear filters</a></div>
</form>
<?php if ($searchErrors): ?>
    <div class="notice notice-error search-filter-errors" role="alert">
        <?php foreach ($searchErrors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
    </div>
<?php else: ?>
    <p class="search-results-summary"><?= $totalResults ? 'Showing ' . $firstResult . '–' . $lastResult . ' of ' . $totalResults . ' profiles' : '0 profiles found' ?></p>
    <section class="profile-grid">
    <?php foreach ($profiles as $profile): ?>
        <article class="profile-card"><?php if ($profile['photo_id']): ?><img class="profile-card-photo" src="photo.php?id=<?= (int) $profile['photo_id'] ?>" alt="Profile photo for <?= e($profile['full_name']) ?>" loading="lazy" decoding="async"><?php else: ?><div class="profile-avatar"><?= e(mb_strtoupper(mb_substr($profile['full_name'], 0, 1))) ?></div><?php endif; ?><div class="profile-card-body"><h2><?= e($profile['full_name']) ?></h2><p class="profile-meta"><?= e(implode(', ', array_filter([$profile['city'], $profile['country']]))) ?: 'Location not shared' ?></p><?php if ($profile['occupation']): ?><p><?= e($profile['occupation']) ?><?= $profile['education'] ? ' · ' . e($profile['education']) : '' ?></p><?php endif; ?><p class="profile-about"><?= e(mb_strimwidth($profile['about_me'] ?? '', 0, 150, '…')) ?></p>
        <div class="card-actions"><a class="text-action" href="?page=view-profile&amp;id=<?= (int) $profile['id'] ?>">View profile</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_saved_profile"><input type="hidden" name="profile_user_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="operation" value="<?= $profile['is_saved'] ? 'remove' : 'save' ?>"><input type="hidden" name="return_page" value="search"><button class="text-action" type="submit"><?= $profile['is_saved'] ? 'Remove saved' : 'Save profile' ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send_interest"><input type="hidden" name="recipient_id" value="<?= (int) $profile['id'] ?>"><button class="button button-small" type="submit">Send interest</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="blocked_id" value="<?= (int) $profile['id'] ?>"><button class="text-action" type="submit">Block</button></form>
        <details class="report-menu"><summary>Report</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="report_user"><input type="hidden" name="reported_id" value="<?= (int) $profile['id'] ?>"><label class="sr-only">Reason<textarea name="reason" required maxlength="1000" placeholder="Tell us what concerns you"></textarea></label><button class="text-action" type="submit">Submit report</button></form></details></div>
        </div></article>
    <?php endforeach; ?>
    </section>
    <?php if (!$profiles): ?><div class="empty-state"><span>⌕</span><h2>No profiles matched these filters</h2><p>Adjust your search criteria or check back later.</p></div><?php endif; ?>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Search result pages">
            <?php if ($currentPage > 1): ?><a class="button button-light button-small" rel="prev" href="<?= e($paginationUrl($currentPage - 1)) ?>">Previous</a><?php endif; ?>
            <span>Page <?= $currentPage ?> of <?= $totalPages ?></span>
            <?php if ($currentPage < $totalPages): ?><a class="button button-light button-small" rel="next" href="<?= e($paginationUrl($currentPage + 1)) ?>">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
