<?php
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
?>
<section class="page-heading"><span class="eyebrow">Your choices</span><h1>Partner preferences.</h1><p>Choose the details that matter to you. Religion and community preferences only affect the compatibility explanation; they never hide profiles.</p></section>
<form class="form-card preferences-form" method="post" action="?page=preferences">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_preferences">
    <div class="form-row">
        <label>Gender preference<select name="gender"><?php foreach (['any' => 'Any gender', 'woman' => 'Woman', 'man' => 'Man', 'nonbinary' => 'Non-binary'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $preferences['gender'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Marital status<select name="marital_status"><?php foreach (['any' => 'Any status', 'never_married' => 'Never married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'annulled' => 'Annulled'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $preferences['marital_status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="form-row">
        <label>Minimum age<input name="min_age" type="number" min="18" max="100" value="<?= e(isset($preferences['min_age']) ? (string) $preferences['min_age'] : '') ?>"></label>
        <label>Maximum age<input name="max_age" type="number" min="18" max="100" value="<?= e(isset($preferences['max_age']) ? (string) $preferences['max_age'] : '') ?>"></label>
    </div>
    <div class="form-row">
        <label>Minimum height <span class="hint">Centimetres</span><input name="min_height_cm" type="number" min="120" max="230" value="<?= e(isset($preferences['min_height_cm']) ? (string) $preferences['min_height_cm'] : '') ?>"></label>
        <label>Maximum height <span class="hint">Centimetres</span><input name="max_height_cm" type="number" min="120" max="230" value="<?= e(isset($preferences['max_height_cm']) ? (string) $preferences['max_height_cm'] : '') ?>"></label>
    </div>
    <div class="form-row"><label>Country<input name="country" maxlength="100" value="<?= e($preferences['country']) ?>"></label><label>Education<input name="education" maxlength="120" value="<?= e($preferences['education']) ?>"></label></div>
    <div class="form-row"><label>Occupation<input name="occupation" maxlength="120" value="<?= e($preferences['occupation']) ?>"></label><label>Religion <span class="hint">Optional</span><input name="religion" maxlength="100" value="<?= e($preferences['religion']) ?>"></label></div>
    <label>Community <span class="hint">Optional</span><input name="community" maxlength="100" value="<?= e($preferences['community']) ?>"></label>
    <p class="muted">Compatibility is a guide based on preferences you choose and details members choose to share. It does not predict relationship outcomes.</p>
    <div class="card-actions"><button class="button" type="submit">Save preferences</button><a class="button button-light" href="?page=matches">View matches</a></div>
</form>
