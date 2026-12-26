<?php
declare(strict_types=1);

function record_admin_moderation_action(
    PDO $pdo,
    int $moderatorId,
    string $action,
    ?int $targetUserId,
    ?int $reportId,
    ?int $profileId,
    ?int $photoId,
    string $note
): void {
    $statement = $pdo->prepare(
        'INSERT INTO admin_moderation_actions
            (moderator_id, target_user_id, report_id, profile_id, photo_id, action_type, note)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $moderatorId,
        $targetUserId,
        $reportId,
        $profileId,
        $photoId,
        $action,
        $note,
    ]);
}

function required_moderation_note(): string
{
    $note = post_string('moderation_note', 1500);
    if ($note === '') {
        throw new DomainException('Add a short moderation note before saving this action.');
    }
    return $note;
}

function admin_query_text(array $query, string $key, int $maximumLength, array &$errors): string
{
    $value = $query[$key] ?? '';
    if (!is_string($value)) {
        $errors[] = 'One or more moderation filters must be text.';
        return '';
    }

    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $maximumLength) {
        $errors[] = 'One or more moderation search terms are too long.';
        $value = mb_substr($value, 0, $maximumLength, 'UTF-8');
    }
    return $value;
}

function admin_query_choice(array $query, string $key, array $choices, string $default, array &$errors): string
{
    $value = $query[$key] ?? $default;
    if (!is_string($value) || !in_array($value, $choices, true)) {
        $errors[] = 'One or more moderation filters are invalid.';
        return $default;
    }
    return $value;
}

function admin_query_page(array $query, string $key, array &$errors): int
{
    $rawPage = $query[$key] ?? '1';
    $page = is_string($rawPage) ? filter_var(trim($rawPage), FILTER_VALIDATE_INT) : false;
    if ($page === false || $page < 1 || $page > 1000000) {
        $errors[] = 'One or more moderation page numbers are invalid.';
        return 1;
    }
    return $page;
}

function admin_paginated_result(PDO $pdo, string $countSql, string $listSql, array $params, int $requestedPage, int $pageSize): array
{
    $countStatement = $pdo->prepare($countSql);
    $countStatement->execute($params);
    $total = (int) $countStatement->fetchColumn();
    $pages = max(1, (int) ceil($total / $pageSize));
    $page = min($requestedPage, $pages);
    $offset = ($page - 1) * $pageSize;

    $statement = $pdo->prepare($listSql . ' LIMIT ? OFFSET ?');
    $pagedParams = array_merge($params, [$pageSize, $offset]);
    foreach ($pagedParams as $index => $value) {
        $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->execute();

    return [
        'rows' => $statement->fetchAll(),
        'total' => $total,
        'page' => $page,
        'pages' => $pages,
    ];
}

function auto_approve_new_users_enabled(PDO $pdo): bool
{
    return app_boolean_setting_enabled($pdo, 'auto_approve_new_users');
}

function auto_approve_photos_enabled(PDO $pdo): bool
{
    return app_boolean_setting_enabled($pdo, 'auto_approve_photos');
}

function handle_admin_toggle_setting(
    PDO $pdo,
    int $staffId,
    string $settingKey,
    string $actionPrefix,
    string $enabledNote,
    string $disabledNote,
    string $enabledFlash,
    string $disabledFlash,
    string $redirectUrl
): never {
    $rawEnabled = $_POST['enabled'] ?? null;
    if (!is_string($rawEnabled) || !in_array($rawEnabled, ['0', '1'], true)) {
        throw new DomainException('Choose a valid auto-approval setting.');
    }
    $targetEnabled = $rawEnabled === '1';
    $pdo->beginTransaction();
    $currentStmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? FOR UPDATE');
    $currentStmt->execute([$settingKey]);
    $currentRaw = $currentStmt->fetchColumn();
    $currentEnabled = $currentRaw !== false && filter_var($currentRaw, FILTER_VALIDATE_BOOLEAN);
    if ($currentEnabled !== $targetEnabled) {
        $upsert = $pdo->prepare(
            "INSERT INTO app_settings (setting_key, setting_value, value_type)
             VALUES (?, ?, 'boolean')
             ON DUPLICATE KEY UPDATE
                 setting_value = VALUES(setting_value),
                 value_type = 'boolean'"
        );
        $upsert->execute([$settingKey, $targetEnabled ? '1' : '0']);
        $actionType = $targetEnabled ? $actionPrefix . '_enabled' : $actionPrefix . '_disabled';
        $auditNote = $targetEnabled ? $enabledNote : $disabledNote;
        record_admin_moderation_action($pdo, $staffId, $actionType, null, null, null, null, $auditNote);
    }
    $pdo->commit();
    flash('success', $targetEnabled ? $enabledFlash : $disabledFlash);
    redirect($redirectUrl);
}

function handle_admin_moderation_action(PDO $pdo, string $action): void
{
    $isToggleAction = in_array($action, ['admin_toggle_auto_approve', 'admin_toggle_auto_approve_photos'], true);
    $staff = in_array($action, ['admin_update_user', 'admin_update_role', 'admin_toggle_auto_approve', 'admin_toggle_auto_approve_photos'], true)
        ? require_admin()
        : require_moderator();
    $staffId = (int) $staff['id'];
    $note = $isToggleAction ? '' : required_moderation_note();

    switch ($action) {
        case 'admin_update_report':
            $reportId = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            if (!$reportId || !in_array($status, ['open', 'reviewing', 'resolved', 'dismissed'], true)) {
                throw new DomainException('Choose a valid report status.');
            }
            $pdo->beginTransaction();
            $reportStatement = $pdo->prepare('SELECT reported_id, status FROM abuse_reports WHERE id = ? FOR UPDATE');
            $reportStatement->execute([$reportId]);
            $report = $reportStatement->fetch();
            if (!$report) {
                throw new DomainException('That report is no longer available.');
            }
            if ($report['status'] === $status) {
                throw new DomainException('The report already has that status.');
            }
            $pdo->prepare('UPDATE abuse_reports SET status = ? WHERE id = ?')->execute([$status, $reportId]);
            record_admin_moderation_action($pdo, $staffId, 'report_' . $status, (int) $report['reported_id'], (int) $reportId, null, null, $note);
            $pdo->commit();
            flash('success', 'The report was updated and the action was recorded.');
            redirect('?page=admin#reports');

        case 'admin_moderate_profile':
            $profileId = filter_input(INPUT_POST, 'profile_id', FILTER_VALIDATE_INT);
            $status = $_POST['moderation_status'] ?? '';
            if (!$profileId || !in_array($status, ['pending', 'approved', 'rejected'], true)) {
                throw new DomainException('Choose a valid profile decision.');
            }
            $pdo->beginTransaction();
            $profileStatement = $pdo->prepare('SELECT user_id, moderation_status FROM profiles WHERE id = ? FOR UPDATE');
            $profileStatement->execute([$profileId]);
            $profile = $profileStatement->fetch();
            if (!$profile) {
                throw new DomainException('That profile is no longer available.');
            }
            if ($profile['moderation_status'] === $status) {
                throw new DomainException('The profile already has that moderation status.');
            }
            $pdo->prepare('UPDATE profiles SET moderation_status = ?, updated_at = NOW() WHERE id = ?')->execute([$status, $profileId]);
            record_admin_moderation_action($pdo, $staffId, 'profile_' . $status, (int) $profile['user_id'], null, (int) $profileId, null, $note);
            $pdo->commit();
            flash('success', 'The profile decision was saved.');
            redirect('?page=admin#profiles');

        case 'admin_moderate_photo':
            $photoId = filter_input(INPUT_POST, 'photo_id', FILTER_VALIDATE_INT);
            $status = $_POST['moderation_status'] ?? '';
            if (!$photoId || !in_array($status, ['pending', 'approved', 'rejected'], true)) {
                throw new DomainException('Choose a valid photo decision.');
            }
            $ownerStatement = $pdo->prepare('SELECT user_id FROM profile_photos WHERE id = ?');
            $ownerStatement->execute([$photoId]);
            $ownerId = $ownerStatement->fetchColumn();
            if (!$ownerId) {
                throw new DomainException('That photo is no longer available.');
            }

            $pdo->beginTransaction();
            $profileLock = $pdo->prepare('SELECT id FROM profiles WHERE user_id = ? FOR UPDATE');
            $profileLock->execute([$ownerId]);
            if (!$profileLock->fetchColumn()) {
                throw new DomainException('That photo owner profile is no longer available.');
            }
            $photoStatement = $pdo->prepare('SELECT moderation_status, is_primary FROM profile_photos WHERE id = ? AND user_id = ? FOR UPDATE');
            $photoStatement->execute([$photoId, $ownerId]);
            $photo = $photoStatement->fetch();
            if (!$photo) {
                throw new DomainException('That photo is no longer available.');
            }
            if ($photo['moderation_status'] === $status) {
                throw new DomainException('The photo already has that moderation status.');
            }

            $pdo->prepare('UPDATE profile_photos SET moderation_status = ?, is_primary = ? WHERE id = ? AND user_id = ?')
                ->execute([$status, $status === 'approved' ? (int) $photo['is_primary'] : 0, $photoId, $ownerId]);
            if ((int) $photo['is_primary'] === 1 && $status !== 'approved') {
                $pdo->prepare('UPDATE profile_photos SET is_primary = 0 WHERE user_id = ?')->execute([$ownerId]);
                $nextPhoto = $pdo->prepare("SELECT id FROM profile_photos WHERE user_id = ? AND moderation_status = 'approved' ORDER BY created_at, id LIMIT 1");
                $nextPhoto->execute([$ownerId]);
                $nextId = $nextPhoto->fetchColumn();
                if ($nextId) {
                    $pdo->prepare('UPDATE profile_photos SET is_primary = 1 WHERE id = ? AND user_id = ?')->execute([$nextId, $ownerId]);
                }
            } elseif ($status === 'approved') {
                if ((int) $photo['is_primary'] === 1) {
                    $pdo->prepare('UPDATE profile_photos SET is_primary = 0 WHERE user_id = ? AND id <> ?')->execute([$ownerId, $photoId]);
                } else {
                    $approvedPrimary = $pdo->prepare("SELECT id FROM profile_photos WHERE user_id = ? AND id <> ? AND is_primary = 1 AND moderation_status = 'approved' LIMIT 1");
                    $approvedPrimary->execute([$ownerId, $photoId]);
                    if (!$approvedPrimary->fetchColumn()) {
                        $pdo->prepare('UPDATE profile_photos SET is_primary = 0 WHERE user_id = ? AND id <> ?')->execute([$ownerId, $photoId]);
                        $pdo->prepare('UPDATE profile_photos SET is_primary = 1 WHERE id = ? AND user_id = ?')->execute([$photoId, $ownerId]);
                    }
                }
            }
            record_admin_moderation_action($pdo, $staffId, 'photo_' . $status, (int) $ownerId, null, null, (int) $photoId, $note);
            $pdo->commit();
            flash('success', 'The photo decision was saved.');
            redirect('?page=admin#photos');

        case 'admin_update_user':
            $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';
            if (!$targetUserId || $targetUserId === $staffId || !in_array($status, ['active', 'suspended'], true)) {
                throw new DomainException('That account cannot be changed.');
            }
            $pdo->beginTransaction();
            $userStatement = $pdo->prepare('SELECT role, status FROM users WHERE id = ? FOR UPDATE');
            $userStatement->execute([$targetUserId]);
            $targetUser = $userStatement->fetch();
            if (!$targetUser || !in_array($targetUser['role'], ['user', 'moderator'], true)
                || !in_array($targetUser['status'], ['active', 'suspended', 'deactivated'], true)) {
                throw new DomainException('Only member and moderator accounts can be suspended or reactivated here.');
            }
            if ($targetUser['status'] === $status) {
                throw new DomainException('The account already has that status.');
            }
            $pdo->prepare('UPDATE users SET status = ?, session_version = session_version + 1, updated_at = NOW() WHERE id = ?')
                ->execute([$status, $targetUserId]);
            $actionType = $status === 'suspended' ? 'user_suspended' : 'user_reactivated';
            record_admin_moderation_action($pdo, $staffId, $actionType, (int) $targetUserId, null, null, null, $note);
            $pdo->commit();
            flash('success', 'The account status was updated.');
            redirect('?page=admin#users');

        case 'admin_update_role':
            $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $role = $_POST['role'] ?? '';
            if (!$targetUserId || $targetUserId === $staffId || !in_array($role, ['user', 'moderator', 'admin'], true)) {
                throw new DomainException('Choose a valid account and role.');
            }

            $pdo->beginTransaction();
            $activeAdministratorIds = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            $userStatement = $pdo->prepare('SELECT role, status FROM users WHERE id = ? FOR UPDATE');
            $userStatement->execute([$targetUserId]);
            $targetUser = $userStatement->fetch();
            if (!$targetUser || !in_array($targetUser['role'], ['user', 'moderator', 'admin'], true)) {
                throw new DomainException('That account is no longer available.');
            }
            if ($targetUser['role'] === $role) {
                throw new DomainException('That account already has this role.');
            }
            if (in_array($role, ['moderator', 'admin'], true) && $targetUser['status'] !== 'active') {
                throw new DomainException('Only active accounts can be assigned staff roles.');
            }
            if ($targetUser['role'] === 'admin' && $targetUser['status'] === 'active' && $role !== 'admin' && count($activeAdministratorIds) <= 1) {
                throw new DomainException('The last active administrator cannot be demoted.');
            }

            $pdo->prepare('UPDATE users SET role = ?, session_version = session_version + 1, updated_at = NOW() WHERE id = ?')
                ->execute([$role, $targetUserId]);
            record_admin_moderation_action($pdo, $staffId, 'user_role_' . $role, (int) $targetUserId, null, null, null, $note);
            $pdo->commit();
            flash('success', 'The account role was updated; its existing sessions have been invalidated.');
            redirect('?page=admin#users');

        case 'admin_toggle_auto_approve':
            handle_admin_toggle_setting(
                $pdo,
                $staffId,
                'auto_approve_new_users',
                'auto_approve',
                'Automatic approval for new users turned ON.',
                'Automatic approval for new users turned OFF.',
                'Auto-approve for new users is now ON. New registrations will be approved automatically.',
                'Auto-approve for new users is now OFF. New registrations will require manual review.',
                '?page=admin#auto-approve'
            );

        case 'admin_toggle_auto_approve_photos':
            handle_admin_toggle_setting(
                $pdo,
                $staffId,
                'auto_approve_photos',
                'auto_approve_photos',
                'Automatic approval for uploaded photos turned ON.',
                'Automatic approval for uploaded photos turned OFF.',
                'Auto-approve for uploaded photos is now ON. Newly uploaded photos will be approved automatically.',
                'Auto-approve for uploaded photos is now OFF. Newly uploaded photos will require manual review.',
                '?page=admin#auto-approve-photos'
            );

        default:
            throw new DomainException('Unknown moderation action.');
    }
}
