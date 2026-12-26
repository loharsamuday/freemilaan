<?php
require_once __DIR__ . '/../app/profile_details.php';

$profileUserId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$profile = ($viewProfileResolved ?? false)
    ? ($viewProfile ?? null)
    : ($profileUserId ? load_visible_member_profile($pdo, (int) $user['id'], $profileUserId) : null);
$photos = [];
$isSaved = false;

if ($profile && $profileUserId) {
    $pdo->prepare(
        'INSERT INTO profile_views (viewer_id, profile_user_id)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE last_viewed_at = CURRENT_TIMESTAMP'
    )->execute([$user['id'], $profileUserId]);
    $statement = $pdo->prepare(
        "SELECT id, is_primary FROM profile_photos
         WHERE user_id = ? AND moderation_status = 'approved'
         ORDER BY is_primary DESC, created_at, id"
    );
    $statement->execute([$profileUserId]);
    $photos = $statement->fetchAll();
    $statement = $pdo->prepare('SELECT 1 FROM saved_profiles WHERE user_id = ? AND profile_user_id = ?');
    $statement->execute([$user['id'], $profileUserId]);
    $isSaved = (bool) $statement->fetchColumn();
}
?>
<?php if (!$profile): ?>
    <section class="empty-state"><span>♡</span><h1>Profile unavailable</h1><p>This profile is private, under review, or no longer available.</p><a class="button" href="?page=search">Back to discover</a></section>
<?php else: ?>
    <section class="page-heading"><span class="eyebrow">Member profile</span><h1><?= e($profile['full_name']) ?></h1><p><?= e(implode(', ', array_filter([$profile['city'], $profile['country']]))) ?: 'Location not shared' ?></p></section>
    <section class="profile-detail">
        <div class="profile-detail-photos">
            <?php if ($photos): foreach ($photos as $photo): ?>
                <img src="photo.php?id=<?= (int) $photo['id'] ?>" alt="Profile photo for <?= e($profile['full_name']) ?>" loading="lazy" decoding="async">
            <?php endforeach; else: ?>
                <div class="profile-detail-avatar"><?= e(mb_strtoupper(mb_substr($profile['full_name'], 0, 1))) ?></div>
            <?php endif; ?>
        </div>
        <div class="profile-detail-content">
            <h2>About <?= e($profile['full_name']) ?></h2>
            <p><?= e($profile['about_me'] ?: 'This member has not added an introduction yet.') ?></p>
            <dl class="profile-facts">
                <div><dt>Age</dt><dd><?= age_from_date($profile['birth_date']) ?></dd></div>
                <div><dt>Gender</dt><dd><?= e(ucfirst($profile['gender'])) ?></dd></div>
                <?php if ($profile['height_cm']): ?><div><dt>Height</dt><dd><?= (int) $profile['height_cm'] ?> cm</dd></div><?php endif; ?>
                <?php if ($profile['marital_status']): ?><div><dt>Marital status</dt><dd><?= e(ucwords(str_replace('_', ' ', $profile['marital_status']))) ?></dd></div><?php endif; ?>
                <?php if ($profile['family_type']): ?><div><dt>Family type</dt><dd><?= e(ucfirst($profile['family_type'])) ?></dd></div><?php endif; ?>
                <?php if ($profile['family_values']): ?><div><dt>Family values</dt><dd><?= e($profile['family_values']) ?></dd></div><?php endif; ?>
                <?php if ($profile['siblings_count'] !== null): ?><div><dt>Siblings</dt><dd><?= (int) $profile['siblings_count'] ?></dd></div><?php endif; ?>
                <?php if ($profile['languages']): ?><div><dt>Languages</dt><dd><?= e($profile['languages']) ?></dd></div><?php endif; ?>
                <?php foreach (['education' => 'Education', 'occupation' => 'Occupation', 'religion' => 'Religion', 'community' => 'Community'] as $field => $label): ?>
                    <?php if ($profile[$field]): ?><div><dt><?= e($label) ?></dt><dd><?= e($profile[$field]) ?></dd></div><?php endif; ?>
                <?php endforeach; ?>
                <?php foreach (['diet' => 'Diet', 'smoking' => 'Smoking', 'drinking' => 'Drinking'] as $field => $label): ?>
                    <?php if ($profile[$field]): ?><div><dt><?= e($label) ?></dt><dd><?= e(ucwords(str_replace('_', ' ', $profile[$field]))) ?></dd></div><?php endif; ?>
                <?php endforeach; ?>
            </dl>
            <?php if ($profile['interests']): ?><section class="profile-story"><h3>Hobbies and interests</h3><p><?= e($profile['interests']) ?></p></section><?php endif; ?>
            <?php if ($profile['partner_expectations']): ?><section class="profile-story"><h3>What I'm looking for</h3><p><?= e($profile['partner_expectations']) ?></p></section><?php endif; ?>
            <div class="card-actions">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_saved_profile"><input type="hidden" name="profile_user_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="operation" value="<?= $isSaved ? 'remove' : 'save' ?>"><input type="hidden" name="return_page" value="view-profile"><button class="button button-light button-small" type="submit"><?= $isSaved ? 'Remove from saved' : 'Save profile' ?></button></form>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send_interest"><input type="hidden" name="recipient_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="return_page" value="view-profile"><button class="button button-small" type="submit">Send interest</button></form>
                <form method="post" data-confirm="Block this member? You will no longer see each other's profiles or be able to message."><?= csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="blocked_id" value="<?= (int) $profile['id'] ?>"><button class="text-action" type="submit">Block</button></form>
                <details class="report-menu"><summary>Report</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="report_user"><input type="hidden" name="reported_id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="return_page" value="view-profile"><label class="sr-only">Reason<textarea name="reason" required maxlength="1000" placeholder="Tell us what concerns you"></textarea></label><button class="text-action" type="submit">Submit report</button></form></details>
            </div>
        </div>
    </section>
<?php endif; ?>
