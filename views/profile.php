<?php
$statement = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
$statement->execute([$user['id']]);
$profile = $statement->fetch() ?: [];
$statement = $pdo->prepare('SELECT id, is_primary, moderation_status, file_size, created_at FROM profile_photos WHERE user_id = ? ORDER BY is_primary DESC, created_at, id');
$statement->execute([$user['id']]);
$photos = $statement->fetchAll();
?>
<section class="page-heading"><span class="eyebrow">Your profile · <?= e(ucfirst($profile['moderation_status'] ?? 'pending')) ?> review</span><h1>Tell your story.</h1><p>Only share what you are comfortable making visible to other members. Profiles appear in discovery after approval.</p></section>
<form class="form-card profile-form" method="post" action="?page=profile">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_profile">
    <div class="form-row"><label>City<input name="city" maxlength="100" value="<?= e($profile['city'] ?? '') ?>"></label><label>Country<input name="country" maxlength="100" value="<?= e($profile['country'] ?? '') ?>"></label></div>
    <div class="form-row"><label>Height <span class="hint">Optional · centimetres</span><input name="height_cm" type="number" min="120" max="230" value="<?= e(isset($profile['height_cm']) ? (string) $profile['height_cm'] : '') ?>"></label><label>Marital status <span class="hint">Optional</span><select name="marital_status"><option value="">Prefer not to say</option><?php foreach (['never_married' => 'Never married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'annulled' => 'Annulled'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($profile['marital_status'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label></div>
    <div class="form-row"><label>Education<input name="education" maxlength="120" value="<?= e($profile['education'] ?? '') ?>"></label><label>Occupation<input name="occupation" maxlength="120" value="<?= e($profile['occupation'] ?? '') ?>"></label></div>
    <div class="form-row"><label>Religion <span class="hint">Optional</span><input name="religion" maxlength="100" value="<?= e($profile['religion'] ?? '') ?>"></label><label>Community <span class="hint">Optional</span><input name="community" maxlength="100" value="<?= e($profile['community'] ?? '') ?>"></label></div>
    <section class="profile-detail-section">
        <h2>Family and language</h2>
        <p class="muted">Optional details are shown only to signed-in members when your profile is visible and approved.</p>
        <div class="form-row">
            <label>Family type<select name="family_type"><option value="">Prefer not to say</option><?php foreach (['nuclear' => 'Nuclear', 'joint' => 'Joint', 'extended' => 'Extended', 'other' => 'Other'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($profile['family_type'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label>Family values<input name="family_values" maxlength="120" value="<?= e($profile['family_values'] ?? '') ?>" placeholder="A few words about your family"></label>
        </div>
        <div class="form-row">
            <label>Number of siblings <span class="hint">Optional · 0–20</span><input name="siblings_count" type="number" min="0" max="20" value="<?= e(isset($profile['siblings_count']) ? (string) $profile['siblings_count'] : '') ?>"></label>
            <label>Languages spoken<input name="languages" maxlength="255" value="<?= e($profile['languages'] ?? '') ?>" placeholder="For example, English, Hindi"></label>
        </div>
    </section>
    <section class="profile-detail-section">
        <h2>Lifestyle</h2>
        <p class="muted">Share only what you are comfortable including in your profile.</p>
        <div class="form-row">
            <label>Diet <span class="hint">Optional</span><select name="diet"><option value="">Prefer not to say</option><?php foreach (['vegetarian' => 'Vegetarian', 'non_vegetarian' => 'Non-vegetarian', 'vegan' => 'Vegan', 'other' => 'Other'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($profile['diet'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label>Smoking <span class="hint">Optional</span><select name="smoking"><option value="">Prefer not to say</option><?php foreach (['never' => 'Never', 'occasionally' => 'Occasionally', 'regularly' => 'Regularly'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($profile['smoking'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        </div>
        <label>Drinking <span class="hint">Optional</span><select name="drinking"><option value="">Prefer not to say</option><?php foreach (['never' => 'Never', 'occasionally' => 'Occasionally', 'regularly' => 'Regularly'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($profile['drinking'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    </section>
    <div class="form-row">
        <label>What I'm looking for <span class="hint">Optional</span><textarea name="partner_expectations" maxlength="1500" rows="4" placeholder="Describe the qualities or values you hope to share..."><?= e($profile['partner_expectations'] ?? '') ?></textarea></label>
        <label>Hobbies and interests <span class="hint">Optional</span><textarea name="interests" maxlength="1000" rows="4" placeholder="What do you enjoy doing in your free time?"><?= e($profile['interests'] ?? '') ?></textarea></label>
    </div>
    <label>Profile visibility<select name="visibility" required><option value="visible" <?= ($profile['visibility'] ?? 'visible') === 'visible' ? 'selected' : '' ?>>Visible to members</option><option value="hidden" <?= ($profile['visibility'] ?? '') === 'hidden' ? 'selected' : '' ?>>Hidden from discovery</option></select></label>
    <label>About me<textarea name="about_me" maxlength="2000" rows="6" placeholder="A little about your values, interests, and what you hope to find..."><?= e($profile['about_me'] ?? '') ?></textarea></label>
    <button class="button" type="submit">Save profile</button>
</form>
<?php
$acceptedPhotoTypes = array_keys(profile_photo_supported_input_types());
$acceptedPhotoLabel = in_array('image/avif', $acceptedPhotoTypes, true) ? 'JPEG, PNG, WebP, or AVIF' : 'JPEG, PNG, or WebP';
$autoApprovePhotosEnabled = app_boolean_setting_enabled($pdo, 'auto_approve_photos');
?>
<section class="photo-manager">
    <div class="section-heading"><div><span class="eyebrow">Profile photos</span><h2>Show a little more of you.</h2></div><span class="muted"><?= count($photos) ?> / <?= PROFILE_PHOTO_MAX_COUNT ?> photos</span></div>
    <p class="muted"><?= e($acceptedPhotoLabel) ?>. Maximum <?= (int) (PROFILE_PHOTO_MAX_BYTES / 1024 / 1024) ?> MB per photo. Uploaded photos are automatically compressed to AVIF/WebP for faster loading and <?= $autoApprovePhotosEnabled ? 'are approved automatically.' : 'appear to other members after moderation.' ?></p>
    <form class="photo-upload-form" method="post" action="?page=profile" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="upload_photos">
        <label for="profile-photos">Choose photos</label>
        <input id="profile-photos" name="photos[]" type="file" accept="<?= e(implode(',', $acceptedPhotoTypes)) ?>" data-max-count="<?= PROFILE_PHOTO_MAX_COUNT ?>" data-max-bytes="<?= PROFILE_PHOTO_MAX_BYTES ?>" multiple required>
        <button class="button button-small" type="submit">Upload selected photos</button>
    </form>
    <?php if ($photos): ?>
        <div class="photo-grid">
            <?php foreach ($photos as $photo): ?>
                <article class="photo-item">
                    <img src="photo.php?id=<?= (int) $photo['id'] ?>" alt="Your profile photo" loading="lazy" decoding="async">
                    <?php if ((int) $photo['is_primary'] === 1): ?><span class="photo-primary-badge">Primary photo</span><?php endif; ?>
                    <?php if ($photo['moderation_status'] !== 'approved'): ?><span class="photo-review-badge"><?= e(ucfirst($photo['moderation_status'])) ?> review</span><?php endif; ?>
                    <div class="photo-actions">
                        <?php if ((int) $photo['is_primary'] !== 1 && $photo['moderation_status'] === 'approved'): ?>
                            <form method="post" action="?page=profile"><?= csrf_field() ?><input type="hidden" name="action" value="set_primary_photo"><input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>"><button class="text-action" type="submit">Make primary</button></form>
                        <?php endif; ?>
                        <form method="post" action="?page=profile" data-confirm="Remove this photo from your profile?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_photo"><input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>"><button class="text-action" type="submit">Delete</button></form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="photo-empty">You have not added any photos yet.</div>
    <?php endif; ?>
</section>
