<?php
require_once __DIR__ . '/../app/matching.php';

$statement = $pdo->prepare('SELECT * FROM partner_preferences WHERE user_id = ?');
$statement->execute([$user['id']]);
$preferences = $statement->fetch() ?: [
    'gender' => 'any',
    'min_age' => null,
    'max_age' => null,
    'min_height_cm' => null,
    'max_height_cm' => null,
    'country' => '',
    'education' => '',
    'occupation' => '',
    'marital_status' => 'any',
    'religion' => '',
    'community' => '',
];
$hasPreferences = profile_matching_preferences_active($preferences);
$statement = $pdo->prepare(
    "SELECT u.id, u.full_name, u.created_at, p.gender,
            TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) AS age,
            p.height_cm, p.marital_status, p.city, p.country, p.education,
            p.occupation, p.religion, p.community, p.about_me,
            (SELECT ph.id FROM profile_photos ph
             WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = 'approved'
             LIMIT 1) AS photo_id,
            EXISTS(SELECT 1 FROM saved_profiles sp WHERE sp.user_id = ? AND sp.profile_user_id = u.id) AS is_saved
     FROM users u
     JOIN profiles p ON p.user_id = u.id
     WHERE u.id <> ? AND u.status = 'active'
       AND p.visibility = 'visible' AND p.moderation_status = 'approved'
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = ?)
       )
     ORDER BY u.created_at DESC
     LIMIT 100"
);
$statement->execute([$user['id'], $user['id'], $user['id'], $user['id']]);
$matches = [];
foreach ($statement->fetchAll() as $candidate) {
    $candidate['match'] = calculate_profile_match($candidate, $preferences);
    $matches[] = $candidate;
}
if ($hasPreferences) {
    usort($matches, static function (array $first, array $second): int {
        return ($second['match']['score'] ?? -1) <=> ($first['match']['score'] ?? -1);
    });
}
?>
<section class="page-heading"><span class="eyebrow">Thoughtful discovery</span><h1>Matches for you.</h1><p>Profiles are ranked by the preferences you selected. No profile is excluded because of religion or community.</p></section>
<?php if (!$hasPreferences): ?><div class="notice notice-success match-hint">Add partner preferences to see an explained compatibility score. Profiles remain browsable without preferences. <a href="?page=preferences">Set preferences</a></div><?php endif; ?>
<?php if ($matches): ?>
    <section class="profile-grid">
        <?php foreach ($matches as $profile): ?>
            <article class="profile-card">
                <?php if ($profile['photo_id']): ?><img class="profile-card-photo" src="photo.php?id=<?= (int) $profile['photo_id'] ?>" alt="Profile photo for <?= e($profile['full_name']) ?>" loading="lazy" decoding="async"><?php else: ?><div class="profile-avatar"><?= e(mb_strtoupper(mb_substr($profile['full_name'], 0, 1))) ?></div><?php endif; ?>
                <div class="profile-card-body">
                    <h2><?= e($profile['full_name']) ?></h2>
                    <p class="profile-meta"><?= (int) $profile['age'] ?> · <?= e(implode(', ', array_filter([$profile['city'], $profile['country']]))) ?: 'Location not shared' ?></p>
                    <?php if ($hasPreferences): ?>
                        <div class="match-score"><?= (int) $profile['match']['score'] ?>% compatibility</div>
                        <?php if ($profile['match']['reasons']): ?><ul class="match-reasons"><?php foreach ($profile['match']['reasons'] as $reason): ?><li><?= e($reason['label']) ?>: <?= $reason['matched'] ? 'Match' : 'Not a match' ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <?php else: ?><p class="muted">Add preferences to see compatibility details.</p><?php endif; ?>
                    <div class="card-actions">
                        <a class="text-action" href="?page=view-profile&amp;id=<?= (int) $profile['id'] ?>">View profile</a>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_saved_profile"><input type="hidden" name="profile_user_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="operation" value="<?= $profile['is_saved'] ? 'remove' : 'save' ?>"><input type="hidden" name="return_page" value="matches"><button class="text-action" type="submit"><?= $profile['is_saved'] ? 'Remove saved' : 'Save profile' ?></button></form>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send_interest"><input type="hidden" name="recipient_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="return_page" value="matches"><button class="button button-small" type="submit">Send interest</button></form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php else: ?>
    <div class="empty-state"><span>♡</span><h2>No compatible profiles to show yet</h2><p>Try broadening your preferences or check again later.</p><a class="button" href="?page=preferences">Edit preferences</a></div>
<?php endif; ?>
