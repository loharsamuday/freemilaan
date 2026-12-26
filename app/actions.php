<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_moderation.php';
require_once __DIR__ . '/matching.php';
require_once __DIR__ . '/messaging.php';
require_once __DIR__ . '/profile_details.php';

function handle_post(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    verify_csrf();
    $sessionUser = current_user();
    if ($sessionUser) {
        refresh_user($pdo, (int) $sessionUser['id']);
    }
    $action = $_POST['action'] ?? '';

    try {
        if (is_string($action) && in_array($action, [
            'admin_update_report',
            'admin_moderate_profile',
            'admin_moderate_photo',
            'admin_update_user',
            'admin_update_role',
            'admin_toggle_auto_approve',
            'admin_toggle_auto_approve_photos',
        ], true)) {
            handle_admin_moderation_action($pdo, $action);
            return;
        }

        switch ($action) {
            case 'register':
                $name = post_string('full_name', 100);
                $email = strtolower(post_string('email', 190));
                $countryCode = $_POST['country_code'] ?? '+91';
                if (!is_string($countryCode)) {
                    throw new DomainException('Select a valid country code.');
                }
                $countryCode = trim($countryCode);
                if (!array_key_exists($countryCode, mobile_country_codes())) {
                    throw new DomainException('Select a valid country code.');
                }
                $rawMobile = post_string('mobile_number', 20);
                if (!preg_match('/\A[0-9]{10}\z/', $rawMobile)) {
                    throw new DomainException('Enter a valid 10-digit mobile number (digits only).');
                }
                $mobileNumber = $countryCode . $rawMobile;
                $password = $_POST['password'] ?? '';
                $passwordConfirm = $_POST['password_confirm'] ?? '';
                $gender = $_POST['gender'] ?? '';
                $birthDate = $_POST['birth_date'] ?? '';
                $birth = is_string($birthDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
                    || !is_string($password) || strlen($password) < 10 || strlen($password) > 1024
                    || !is_string($passwordConfirm) || !hash_equals($password, $passwordConfirm)
                    || !in_array($gender, ['woman', 'man', 'nonbinary'], true)
                    || !$birth || $birth->format('Y-m-d') !== $birthDate
                    || $birth > new DateTimeImmutable('today -18 years')
                    || $birth < new DateTimeImmutable('today -120 years')
                    || empty($_POST['terms'])) {
                    throw new DomainException('Enter valid details, choose a password of at least 10 characters, confirm you are 18 or older, and accept the terms.');
                }
                $statement = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $statement->execute([$email]);
                if ($statement->fetch()) {
                    throw new DomainException('An account already uses that email address.');
                }
                $pdo->beginTransaction();
                $autoApprove = auto_approve_new_users_enabled($pdo);
                $initialModerationStatus = $autoApprove ? 'approved' : 'pending';
                $statement = $pdo->prepare('INSERT INTO users (full_name, email, mobile_number, password_hash) VALUES (?, ?, ?, ?)');
                $statement->execute([$name, $email, $mobileNumber, password_hash($password, PASSWORD_DEFAULT)]);
                $userId = (int) $pdo->lastInsertId();
                $statement = $pdo->prepare('INSERT INTO profiles (user_id, gender, birth_date, moderation_status) VALUES (?, ?, ?, ?)');
                $statement->execute([$userId, $gender, $birthDate, $initialModerationStatus]);
                $pdo->commit();
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => $userId, 'full_name' => $name, 'email' => $email, 'role' => 'user', 'status' => 'active', 'session_version' => 0];
                flash(
                    'success',
                    $autoApprove
                        ? 'Welcome to FreeMilaan. Your profile is approved—add a few details so others can discover you.'
                        : 'Welcome to FreeMilaan. Add a few details to help others discover your profile.'
                );
                redirect('?page=dashboard');

            case 'login':
                $email = strtolower(post_string('email', 190));
                $password = $_POST['password'] ?? '';
                $ip = mb_substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 45);
                $statement = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
                $statement->execute([$email]);
                if ((int) $statement->fetchColumn() >= 10) {
                    throw new DomainException('Too many sign-in attempts. Please wait 15 minutes and try again.');
                }
                $statement = $pdo->prepare('SELECT id, full_name, email, password_hash, role, status, session_version FROM users WHERE email = ?');
                $statement->execute([$email]);
                $user = $statement->fetch();
                if (!$user || $user['status'] !== 'active' || !is_string($password) || !password_verify($password, $user['password_hash'])) {
                    $statement = $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
                    $statement->execute([$email, $ip]);
                    throw new DomainException('Email or password is incorrect.');
                }
                $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
                session_regenerate_id(true);
                unset($user['password_hash']);
                $_SESSION['user'] = $user;
                redirect(in_array($user['role'], ['admin', 'moderator'], true) ? '?page=admin' : '?page=dashboard');

            case 'forgot_password':
                unset($_SESSION['dev_reset_link']);
                $email = strtolower(post_string('email', 190));
                $developmentDisplay = password_reset_dev_display_enabled();
                $emailReady = password_reset_email_ready();

                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $userStatement = $pdo->prepare("SELECT id, email FROM users WHERE email = ? AND status = 'active'");
                    $userStatement->execute([$email]);
                    $account = $userStatement->fetch();
                    if ($account) {
                        $pdo->beginTransaction();
                        $lock = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'active' FOR UPDATE");
                        $lock->execute([$account['id']]);
                        if ($lock->fetchColumn()) {
                            $rateLimit = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
                            $rateLimit->execute([$account['id']]);
                            if ((int) $rateLimit->fetchColumn() < 3) {
                                $token = bin2hex(random_bytes(32));
                                $resetLink = password_reset_link($token);
                                if ($resetLink && ($emailReady || $developmentDisplay)) {
                                    $ttlMinutes = password_reset_ttl_minutes();
                                    $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                                        ->execute([$account['id']]);
                                    $pdo->prepare(
                                        'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                                         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . $ttlMinutes . ' MINUTE))'
                                    )->execute([$account['id'], hash('sha256', $token)]);
                                    $pdo->commit();

                                    if ($developmentDisplay) {
                                        $_SESSION['dev_reset_link'] = $resetLink;
                                    }
                                    if ($emailReady) {
                                        send_password_reset_email($account['email'], $resetLink);
                                    }
                                } else {
                                    $pdo->commit();
                                    error_log('FreeMilaan password recovery is not configured with a valid base URL or delivery method.');
                                }
                            } else {
                                $pdo->commit();
                            }
                        } else {
                            $pdo->commit();
                        }
                    }
                }
                if (filter_var(PASSWORD_RESET_EMAIL_ENABLED, FILTER_VALIDATE_BOOLEAN) && !$emailReady) {
                    error_log('FreeMilaan password reset email settings are incomplete.');
                }
                flash('success', 'If an active account uses that email, password reset instructions will be sent if delivery is configured.');
                redirect('?page=forgot-password');

            case 'reset_password':
                $token = $_POST['token'] ?? '';
                $password = $_POST['password'] ?? '';
                $confirmation = $_POST['password_confirm'] ?? '';
                if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)
                    || !is_string($password) || strlen($password) < 10 || strlen($password) > 1024
                    || !is_string($confirmation) || !hash_equals($password, $confirmation)) {
                    throw new DomainException('Enter a matching password of at least 10 characters.');
                }

                $pdo->beginTransaction();
                $tokenHash = hash('sha256', $token);
                $tokenStatement = $pdo->prepare(
                    "SELECT user_id FROM password_reset_tokens
                     WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()"
                );
                $tokenStatement->execute([$tokenHash]);
                $resetUserId = $tokenStatement->fetchColumn();
                if (!$resetUserId) {
                    throw new DomainException('This reset link is invalid or has expired. Request a new one.');
                }
                $userLock = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'active' FOR UPDATE");
                $userLock->execute([$resetUserId]);
                if (!$userLock->fetchColumn()) {
                    throw new DomainException('This reset link is invalid or has expired. Request a new one.');
                }
                $tokenRecheck = $pdo->prepare(
                    "SELECT id FROM password_reset_tokens
                     WHERE token_hash = ? AND user_id = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE"
                );
                $tokenRecheck->execute([$tokenHash, $resetUserId]);
                if (!$tokenRecheck->fetchColumn()) {
                    throw new DomainException('This reset link is invalid or has expired. Request a new one.');
                }

                $pdo->prepare('UPDATE users SET password_hash = ?, session_version = session_version + 1, updated_at = NOW() WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $resetUserId]);
                $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                    ->execute([$resetUserId]);
                $pdo->commit();

                unset($_SESSION['user'], $_SESSION['csrf_token'], $_SESSION['dev_reset_link']);
                session_regenerate_id(true);
                flash('success', 'Your password has been updated. Sign in with your new password.');
                redirect('?page=login');

            case 'logout':
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $params = session_get_cookie_params();
                    setcookie(session_name(), '', [
                        'expires' => time() - 42000,
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => $params['secure'],
                        'httponly' => $params['httponly'],
                        'samesite' => $params['samesite'] ?: 'Lax',
                    ]);
                }
                session_destroy();
                redirect('?page=home');

            case 'save_profile':
                $user = require_login();
                $about = post_string('about_me', 2000);
                $city = post_string('city', 100);
                $country = post_string('country', 100);
                $occupation = post_string('occupation', 120);
                $education = post_string('education', 120);
                $religion = post_string('religion', 100);
                $community = post_string('community', 100);
                $extendedDetails = profile_extended_details_from_post();
                $visibility = $_POST['visibility'] ?? '';
                $heightValue = $_POST['height_cm'] ?? '';
                $maritalStatus = $_POST['marital_status'] ?? '';
                if (!is_string($heightValue) || !is_string($maritalStatus)) {
                    throw new DomainException('Enter valid profile details.');
                }
                $heightValue = trim($heightValue);
                $height = null;
                if ($heightValue !== '') {
                    $height = filter_var($heightValue, FILTER_VALIDATE_INT);
                    if ($height === false || $height < 120 || $height > 230) {
                        throw new DomainException('Height must be between 120 and 230 centimetres.');
                    }
                }
                if ($maritalStatus !== '' && !in_array($maritalStatus, ['never_married', 'divorced', 'widowed', 'annulled'], true)) {
                    throw new DomainException('Choose a valid marital status.');
                }
                if (!is_string($visibility) || !in_array($visibility, ['visible', 'hidden'], true)) {
                    throw new DomainException('Choose whether your profile should be visible or hidden.');
                }
                $pdo->beginTransaction();
                $statusLock = $pdo->prepare('SELECT moderation_status FROM profiles WHERE user_id = ? FOR UPDATE');
                $statusLock->execute([$user['id']]);
                $currentModerationStatus = $statusLock->fetchColumn();
                $autoApprove = auto_approve_new_users_enabled($pdo);
                $nextModerationStatus = ($autoApprove && is_string($currentModerationStatus) && $currentModerationStatus !== 'rejected')
                    ? 'approved'
                    : 'pending';
                $statement = $pdo->prepare(
                    "UPDATE profiles
                     SET about_me = ?, city = ?, country = ?, occupation = ?, education = ?, religion = ?, community = ?,
                         family_type = ?, family_values = ?, siblings_count = ?, languages = ?, diet = ?, smoking = ?, drinking = ?,
                         partner_expectations = ?, interests = ?, height_cm = ?, marital_status = ?, visibility = ?,
                         moderation_status = ?, updated_at = NOW()
                     WHERE user_id = ?"
                );
                $statement->execute([
                    $about,
                    $city,
                    $country,
                    $occupation,
                    $education,
                    $religion,
                    $community,
                    $extendedDetails['family_type'],
                    $extendedDetails['family_values'],
                    $extendedDetails['siblings_count'],
                    $extendedDetails['languages'],
                    $extendedDetails['diet'],
                    $extendedDetails['smoking'],
                    $extendedDetails['drinking'],
                    $extendedDetails['partner_expectations'],
                    $extendedDetails['interests'],
                    $height,
                    $maritalStatus !== '' ? $maritalStatus : null,
                    $visibility,
                    $nextModerationStatus,
                    $user['id'],
                ]);
                $pdo->commit();
                flash(
                    'success',
                    $nextModerationStatus === 'approved'
                        ? 'Your profile has been saved and is approved.'
                        : 'Your profile has been saved and sent for moderator review.'
                );
                redirect('?page=profile');

            case 'upload_photos':
                $user = require_login();
                $files = normalize_uploaded_photos($_FILES['photos'] ?? null);
                $summary = save_profile_photos($pdo, (int) $user['id'], $files);
                $label = $summary['count'] === 1 ? 'Your photo was' : 'Your photos were';
                $formatLabel = implode('/', $summary['formats']);
                $statusSuffix = ($summary['moderation_status'] ?? 'pending') === 'approved'
                    ? 'and uploaded. ' . ($summary['count'] === 1 ? 'It is now approved.' : 'They are now approved.')
                    : 'and uploaded for moderator review.';
                flash(
                    'success',
                    $label . ' compressed to ' . $formatLabel
                    . ' (' . format_bytes($summary['original_bytes']) . ' → ' . format_bytes($summary['compressed_bytes']) . ') '
                    . $statusSuffix
                );
                redirect('?page=profile');

            case 'set_primary_photo':
                $user = require_login();
                $photoId = filter_input(INPUT_POST, 'photo_id', FILTER_VALIDATE_INT);
                if (!$photoId) {
                    throw new DomainException('Choose a valid photo.');
                }
                $pdo->beginTransaction();
                $profileLock = $pdo->prepare('SELECT id FROM profiles WHERE user_id = ? FOR UPDATE');
                $profileLock->execute([$user['id']]);
                $photo = $pdo->prepare("SELECT id FROM profile_photos WHERE id = ? AND user_id = ? AND moderation_status = 'approved' FOR UPDATE");
                $photo->execute([$photoId, $user['id']]);
                if (!$photo->fetchColumn()) {
                    throw new DomainException('That photo is no longer available.');
                }
                $pdo->prepare('UPDATE profile_photos SET is_primary = 0 WHERE user_id = ?')->execute([$user['id']]);
                $pdo->prepare('UPDATE profile_photos SET is_primary = 1 WHERE id = ? AND user_id = ?')->execute([$photoId, $user['id']]);
                $pdo->commit();
                flash('success', 'Your primary profile photo has been updated.');
                redirect('?page=profile');

            case 'delete_photo':
                $user = require_login();
                $photoId = filter_input(INPUT_POST, 'photo_id', FILTER_VALIDATE_INT);
                if (!$photoId) {
                    throw new DomainException('Choose a valid photo.');
                }
                if (delete_profile_photo($pdo, (int) $user['id'], $photoId)) {
                    flash('success', 'The photo was removed from your profile.');
                } else {
                    flash('error', 'The photo was removed from your profile, but its private file could not be fully cleaned up. Contact the site administrator.');
                }
                redirect('?page=profile');

            case 'send_interest':
                $user = require_login();
                $recipient = filter_input(INPUT_POST, 'recipient_id', FILTER_VALIDATE_INT);
                $returnPage = $_POST['return_page'] ?? 'search';
                if (!$recipient || $recipient === (int) $user['id']) {
                    throw new DomainException('That profile cannot receive an interest request.');
                }
                $pdo->beginTransaction();
                $blocked = $pdo->prepare('SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
                $blocked->execute([$user['id'], $recipient, $recipient, $user['id']]);
                if ($blocked->fetchColumn()) {
                    throw new DomainException('This interest request cannot be sent.');
                }
                $pair = [min((int) $user['id'], $recipient), max((int) $user['id'], $recipient)];
                $connected = $pdo->prepare('SELECT 1 FROM connections WHERE user_one_id = ? AND user_two_id = ? FOR UPDATE');
                $connected->execute($pair);
                if ($connected->fetchColumn()) {
                    throw new DomainException('You are already connected with this member.');
                }
                $existing = $pdo->prepare('SELECT 1 FROM interests WHERE sender_id = ? AND recipient_id = ? FOR UPDATE');
                $existing->execute([$user['id'], $recipient]);
                if ($existing->fetchColumn()) {
                    throw new DomainException('You have already sent an interest to that profile.');
                }
                $reversePending = $pdo->prepare("SELECT 1 FROM interests WHERE sender_id = ? AND recipient_id = ? AND status = 'pending' FOR UPDATE");
                $reversePending->execute([$recipient, $user['id']]);
                if ($reversePending->fetchColumn()) {
                    throw new DomainException('This member has already sent you an interest. Respond to it on your Interests page.');
                }
                $statement = $pdo->prepare("INSERT INTO interests (sender_id, recipient_id) SELECT ?, u.id FROM users u JOIN profiles p ON p.user_id = u.id AND p.visibility = 'visible' AND p.moderation_status = 'approved' WHERE u.id = ? AND u.status = 'active'");
                $statement->execute([$user['id'], $recipient]);
                if (!$statement->rowCount()) {
                    throw new DomainException('That profile is unavailable.');
                }
                $pdo->commit();
                flash('success', 'Interest sent.');
                if (!is_string($returnPage) || !in_array($returnPage, ['search', 'matches', 'view-profile'], true)) {
                    $returnPage = 'search';
                }
                redirect($returnPage === 'view-profile'
                    ? '?page=view-profile&id=' . $recipient
                    : '?page=' . $returnPage);

            case 'respond_interest':
                $user = require_login();
                $interestId = filter_input(INPUT_POST, 'interest_id', FILTER_VALIDATE_INT);
                $response = $_POST['response'] ?? '';
                if (!$interestId || !in_array($response, ['accepted', 'rejected'], true)) {
                    throw new DomainException('That request could not be updated.');
                }
                $pdo->beginTransaction();
                $pairStatement = $pdo->prepare('SELECT sender_id, recipient_id, status FROM interests WHERE id = ? AND recipient_id = ? FOR UPDATE');
                $pairStatement->execute([$interestId, $user['id']]);
                $pair = $pairStatement->fetch();
                if (!$pair || $pair['status'] !== 'pending') {
                    throw new DomainException('That interest request is no longer pending.');
                }
                $senderId = (int) $pair['sender_id'];
                if ($response === 'accepted') {
                    $senderLock = $pdo->prepare('SELECT status FROM users WHERE id = ? FOR UPDATE');
                    $senderLock->execute([$senderId]);
                    if ($senderLock->fetchColumn() !== 'active') {
                        throw new DomainException('This request can no longer be accepted.');
                    }
                    $blocked = $pdo->prepare('SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
                    $blocked->execute([$user['id'], $senderId, $senderId, $user['id']]);
                    if ($blocked->fetchColumn()) {
                        throw new DomainException('This request cannot be accepted.');
                    }
                }
                $statement = $pdo->prepare("UPDATE interests SET status = ?, updated_at = NOW() WHERE id = ? AND recipient_id = ? AND status = 'pending'");
                $statement->execute([$response, $interestId, $user['id']]);
                if ($statement->rowCount() !== 1) {
                    throw new DomainException('That interest request is no longer pending.');
                }
                if ($response === 'accepted') {
                    $connection = $pdo->prepare('INSERT IGNORE INTO connections (user_one_id, user_two_id) VALUES (?, ?)');
                    $connection->execute([min($senderId, (int) $pair['recipient_id']), max($senderId, (int) $pair['recipient_id'])]);
                }
                $pdo->commit();
                flash('success', 'Request updated.');
                redirect('?page=interests');

            case 'send_message':
                $user = require_login();
                $recipient = filter_input(INPUT_POST, 'recipient_id', FILTER_VALIDATE_INT);
                $body = post_string('body', 2000);
                if (!$recipient || $recipient === (int) $user['id'] || $body === '') {
                    throw new DomainException('Enter a message and choose a connection.');
                }
                $pdo->beginTransaction();
                $accountLock = $pdo->prepare('SELECT id, status FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
                $accountLock->execute([$user['id'], $recipient]);
                $lockedAccounts = [];
                foreach ($accountLock->fetchAll() as $account) {
                    $lockedAccounts[(int) $account['id']] = $account['status'];
                }
                if (($lockedAccounts[(int) $user['id']] ?? null) !== 'active'
                    || ($lockedAccounts[$recipient] ?? null) !== 'active') {
                    throw new DomainException('Messaging is available only to active accounts.');
                }
                enforce_message_rate_limit($pdo, (int) $user['id']);
                $pair = [min((int) $user['id'], $recipient), max((int) $user['id'], $recipient)];
                $statement = $pdo->prepare('SELECT 1 FROM connections WHERE user_one_id = ? AND user_two_id = ?');
                $statement->execute($pair);
                $blocked = $pdo->prepare('SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
                $blocked->execute([$user['id'], $recipient, $recipient, $user['id']]);
                if (!$statement->fetchColumn() || $blocked->fetchColumn()) {
                    throw new DomainException('Messaging is available only to accepted connections.');
                }
                $statement = $pdo->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?, ?, ?)');
                $statement->execute([$user['id'], $recipient, $body]);
                $pdo->commit();
                redirect('?page=messages&with=' . $recipient);

            case 'block_user':
                $user = require_login();
                $blockedId = filter_input(INPUT_POST, 'blocked_id', FILTER_VALIDATE_INT);
                if (!$blockedId || $blockedId === (int) $user['id']) {
                    throw new DomainException('That account cannot be blocked.');
                }
                $targetExists = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
                $targetExists->execute([$blockedId]);
                if (!$targetExists->fetchColumn()) {
                    throw new DomainException('That account cannot be blocked.');
                }
                $pdo->prepare('INSERT IGNORE INTO blocked_users (blocker_id, blocked_id) VALUES (?, ?)')->execute([$user['id'], $blockedId]);
                flash('success', 'The account has been blocked.');
                $returnPage = $_POST['return_page'] ?? '';
                $returnWith = filter_input(INPUT_POST, 'return_with', FILTER_VALIDATE_INT);
                if ($returnPage === 'messages' && $returnWith === $blockedId) {
                    redirect('?page=messages');
                }
                redirect('?page=search');

            case 'report_user':
                $user = require_login();
                $reported = filter_input(INPUT_POST, 'reported_id', FILTER_VALIDATE_INT);
                $reason = post_string('reason', 1000);
                if (!$reported || $reported === (int) $user['id'] || $reason === '') {
                    throw new DomainException('Choose a reason and try again.');
                }
                $targetExists = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
                $targetExists->execute([$reported]);
                if (!$targetExists->fetchColumn()) {
                    throw new DomainException('That account cannot be reported.');
                }
                $returnPage = $_POST['return_page'] ?? '';
                $returnWith = filter_input(INPUT_POST, 'return_with', FILTER_VALIDATE_INT);
                if ($returnPage === 'messages') {
                    if ($returnWith !== $reported) {
                        throw new DomainException('Choose a valid conversation to report.');
                    }
                    $pair = [min((int) $user['id'], $reported), max((int) $user['id'], $reported)];
                    $connection = $pdo->prepare('SELECT 1 FROM connections WHERE user_one_id = ? AND user_two_id = ?');
                    $connection->execute($pair);
                    $blocked = $pdo->prepare('SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
                    $blocked->execute([$user['id'], $reported, $reported, $user['id']]);
                    if (!$connection->fetchColumn() || $blocked->fetchColumn()) {
                        throw new DomainException('That conversation is no longer available.');
                    }
                }
                $pdo->prepare('INSERT INTO abuse_reports (reporter_id, reported_id, reason) VALUES (?, ?, ?)')->execute([$user['id'], $reported, $reason]);
                flash('success', 'Thank you. Your report was submitted for review.');
                if ($returnPage === 'messages') {
                    redirect('?page=messages&with=' . $reported);
                }
                if ($returnPage === 'view-profile') {
                    redirect('?page=view-profile&id=' . $reported);
                }
                redirect('?page=search');

            case 'toggle_saved_profile':
                $user = require_login();
                $profileUserId = filter_input(INPUT_POST, 'profile_user_id', FILTER_VALIDATE_INT);
                $operation = $_POST['operation'] ?? '';
                $returnPage = $_POST['return_page'] ?? 'search';
                if (!$profileUserId || $profileUserId === (int) $user['id']
                    || !in_array($operation, ['save', 'remove'], true)) {
                    throw new DomainException('That profile cannot be saved.');
                }

                if ($operation === 'save') {
                    $available = $pdo->prepare(
                        "SELECT 1
                         FROM users u
                         JOIN profiles p ON p.user_id = u.id
                         WHERE u.id = ? AND u.status = 'active'
                           AND p.visibility = 'visible' AND p.moderation_status = 'approved'
                           AND NOT EXISTS (
                               SELECT 1 FROM blocked_users b
                               WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
                                  OR (b.blocker_id = u.id AND b.blocked_id = ?)
                           )"
                    );
                    $available->execute([$profileUserId, $user['id'], $user['id']]);
                    if (!$available->fetchColumn()) {
                        throw new DomainException('That profile is unavailable.');
                    }
                    $pdo->prepare('INSERT IGNORE INTO saved_profiles (user_id, profile_user_id) VALUES (?, ?)')
                        ->execute([$user['id'], $profileUserId]);
                    flash('success', 'Profile saved to your shortlist.');
                } else {
                    $pdo->prepare('DELETE FROM saved_profiles WHERE user_id = ? AND profile_user_id = ?')
                        ->execute([$user['id'], $profileUserId]);
                    flash('success', 'Profile removed from your shortlist.');
                }

                if (!is_string($returnPage) || !in_array($returnPage, ['search', 'saved', 'matches', 'view-profile'], true)) {
                    $returnPage = 'search';
                }
                redirect($returnPage === 'view-profile'
                    ? '?page=view-profile&id=' . $profileUserId
                    : '?page=' . $returnPage);

            case 'save_preferences':
                $user = require_login();
                $preferences = matching_preferences_from_post();
                $pdo->prepare(
                    'INSERT INTO partner_preferences
                        (user_id, gender, min_age, max_age, min_height_cm, max_height_cm,
                         country, education, occupation, marital_status, religion, community)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        gender = VALUES(gender),
                        min_age = VALUES(min_age),
                        max_age = VALUES(max_age),
                        min_height_cm = VALUES(min_height_cm),
                        max_height_cm = VALUES(max_height_cm),
                        country = VALUES(country),
                        education = VALUES(education),
                        occupation = VALUES(occupation),
                        marital_status = VALUES(marital_status),
                        religion = VALUES(religion),
                        community = VALUES(community),
                        updated_at = NOW()'
                )->execute([
                    $user['id'],
                    $preferences['gender'],
                    $preferences['min_age'],
                    $preferences['max_age'],
                    $preferences['min_height_cm'],
                    $preferences['max_height_cm'],
                    $preferences['country'],
                    $preferences['education'],
                    $preferences['occupation'],
                    $preferences['marital_status'],
                    $preferences['religion'],
                    $preferences['community'],
                ]);
                flash('success', 'Your partner preferences were saved.');
                redirect('?page=preferences');

            case 'change_password':
                $user = require_login();
                $currentPassword = $_POST['current_password'] ?? '';
                $newPassword = $_POST['new_password'] ?? '';
                $confirmation = $_POST['password_confirm'] ?? '';
                if (!is_string($currentPassword) || $currentPassword === ''
                    || !is_string($newPassword) || strlen($newPassword) < 10 || strlen($newPassword) > 1024
                    || !is_string($confirmation) || !hash_equals($newPassword, $confirmation)) {
                    throw new DomainException('Enter your current password and a matching new password of at least 10 characters.');
                }
                if (hash_equals($currentPassword, $newPassword)) {
                    throw new DomainException('Choose a new password different from your current password.');
                }
                $pdo->beginTransaction();
                $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? AND status = ? FOR UPDATE');
                $statement->execute([$user['id'], 'active']);
                $account = $statement->fetch();
                if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
                    throw new DomainException('Your current password is incorrect.');
                }
                $pdo->prepare('UPDATE users SET password_hash = ?, session_version = session_version + 1, updated_at = NOW() WHERE id = ?')
                    ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
                $pdo->commit();
                $_SESSION['user']['session_version'] = (int) $_SESSION['user']['session_version'] + 1;
                session_regenerate_id(true);
                flash('success', 'Your password was changed. Other active sessions have been signed out.');
                redirect('?page=settings');

            case 'deactivate_account':
                $user = require_login();
                $currentPassword = $_POST['current_password'] ?? '';
                if (!is_string($currentPassword) || $currentPassword === '') {
                    throw new DomainException('Enter your current password to deactivate the account.');
                }
                $pdo->beginTransaction();
                $cannotDeactivateLastAdministrator = false;
                if ($user['role'] === 'admin') {
                    $activeAdministrators = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id FOR UPDATE")
                        ->fetchAll(PDO::FETCH_COLUMN);
                    $cannotDeactivateLastAdministrator = count($activeAdministrators) <= 1;
                }
                $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? AND status = ? FOR UPDATE');
                $statement->execute([$user['id'], 'active']);
                $account = $statement->fetch();
                if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
                    throw new DomainException('Your current password is incorrect.');
                }
                if ($cannotDeactivateLastAdministrator) {
                    throw new DomainException('The last active administrator cannot be deactivated.');
                }
                $pdo->prepare("UPDATE users SET status = 'deactivated', session_version = session_version + 1, updated_at = NOW() WHERE id = ?")
                    ->execute([$user['id']]);
                $pdo->commit();
                unset($_SESSION['user']);
                session_regenerate_id(true);
                flash('success', 'Your account has been deactivated. Contact the site administrator if you need it reactivated.');
                redirect('?page=home');

            case 'delete_account':
                $user = require_login();
                $currentPassword = $_POST['current_password'] ?? '';
                $confirmation = $_POST['confirm_deletion'] ?? '';
                if (!is_string($currentPassword) || $currentPassword === '' || $confirmation !== '1') {
                    throw new DomainException('Enter your current password and confirm that you understand this deletion is permanent.');
                }
                $cleanupComplete = permanently_delete_account($pdo, (int) $user['id'], $currentPassword);
                $_SESSION = [];
                session_regenerate_id(true);
                if ($cleanupComplete) {
                    flash('success', 'Your account and messages were permanently deleted.');
                } else {
                    flash('error', 'Your account and messages were deleted, but some private photo files need administrator cleanup.');
                }
                redirect('?page=home');

            case 'unblock_user':
                $user = require_login();
                $blockedId = filter_input(INPUT_POST, 'blocked_id', FILTER_VALIDATE_INT);
                if (!$blockedId || $blockedId === (int) $user['id']) {
                    throw new DomainException('Choose a valid account to unblock.');
                }
                $pdo->prepare('DELETE FROM blocked_users WHERE blocker_id = ? AND blocked_id = ?')
                    ->execute([$user['id'], $blockedId]);
                flash('success', 'The account was removed from your blocked list.');
                redirect('?page=blocked');

            default:
                throw new DomainException('Unknown action.');
        }
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $exception->getMessage());
        redirect_to_current_page();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('FreeMilaan request failed: ' . $exception->getMessage());
        flash('error', 'We could not complete that request. Please check your details and try again.');
        redirect_to_current_page();
    }
}
