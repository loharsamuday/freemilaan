<?php
$statement = $pdo->prepare(
    "SELECT u.id, u.full_name, p.city, p.country, p.education, p.occupation, p.about_me,
            (SELECT ph.id FROM profile_photos ph
             WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = 'approved'
             LIMIT 1) AS photo_id,
            s.created_at AS saved_at
     FROM saved_profiles s
     JOIN users u ON u.id = s.profile_user_id AND u.status = 'active'
     JOIN profiles p ON p.user_id = u.id
         AND p.visibility = 'visible' AND p.moderation_status = 'approved'
     WHERE s.user_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = s.user_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = s.user_id)
       )
     ORDER BY s.created_at DESC
     LIMIT 100"
);
$statement->execute([$user['id']]);
$profiles = $statement->fetchAll();
?>
<section class="page-heading"><span class="eyebrow">Your shortlist</span><h1>Saved profiles.</h1><p>Keep profiles you would like to revisit. You can remove a saved profile at any time.</p></section>
<?php if ($profiles): ?>
    <section class="profile-grid">
        <?php foreach ($profiles as $profile): ?>
            <article class="profile-card">
                <?php if ($profile['photo_id']): ?><img class="profile-card-photo" src="photo.php?id=<?= (int) $profile['photo_id'] ?>" alt="Profile photo for <?= e($profile['full_name']) ?>" loading="lazy" decoding="async"><?php else: ?><div class="profile-avatar"><?= e(mb_strtoupper(mb_substr($profile['full_name'], 0, 1))) ?></div><?php endif; ?>
                <div class="profile-card-body"><h2><?= e($profile['full_name']) ?></h2><p class="profile-meta"><?= e(implode(', ', array_filter([$profile['city'], $profile['country']]))) ?: 'Location not shared' ?></p>
                    <?php if ($profile['occupation']): ?><p><?= e($profile['occupation']) ?><?= $profile['education'] ? ' · ' . e($profile['education']) : '' ?></p><?php endif; ?>
                    <p class="profile-about"><?= e(mb_strimwidth($profile['about_me'] ?? '', 0, 150, '…')) ?></p>
                    <div class="card-actions"><a class="text-action" href="?page=view-profile&amp;id=<?= (int) $profile['id'] ?>">View profile</a><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_saved_profile"><input type="hidden" name="profile_user_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="operation" value="remove"><input type="hidden" name="return_page" value="saved"><button class="text-action" type="submit">Remove saved</button></form></div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php else: ?>
    <div class="empty-state"><span>♡</span><h2>No saved profiles yet</h2><p>Save profiles while you discover, and they will be collected here.</p><a class="button" href="?page=search">Discover profiles</a></div>
<?php endif; ?>
