<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/actions.php';
handle_post($pdo);

$page = $_GET['page'] ?? 'home';
$allowedPages = ['home', 'about', 'how-it-works', 'safety', 'faq', 'contact', 'privacy', 'terms', 'login', 'register', 'forgot-password', 'reset-password', 'dashboard', 'profile', 'view-profile', 'saved', 'preferences', 'matches', 'settings', 'blocked', 'search', 'interests', 'messages', 'admin', 'db-manager', 'deploy'];
if (!is_string($page) || !in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'home';
}
if (in_array($page, ['forgot-password', 'reset-password'], true)) {
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');
}

$user = current_user();
if ($user) {
    $user = refresh_user($pdo, (int) $user['id']);
}
$message = take_flash();

if (in_array($page, ['dashboard', 'profile', 'view-profile', 'saved', 'preferences', 'matches', 'settings', 'blocked', 'search', 'interests', 'messages', 'admin', 'db-manager', 'deploy'], true)) {
    header('Cache-Control: private, no-store');
    if (in_array($page, ['db-manager', 'deploy'], true)) {
        $user = require_admin();
    } elseif ($page === 'admin') {
        $user = require_moderator();
    } else {
        $user = require_login();
    }
}

$viewProfile = null;
$viewProfileResolved = false;
if ($page === 'view-profile') {
    require_once __DIR__ . '/app/profile_details.php';
    $profileUserId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($profileUserId) {
        $viewProfile = load_visible_member_profile($pdo, (int) $user['id'], $profileUserId);
    }
    $viewProfileResolved = true;
    if (!$viewProfile) {
        http_response_code(404);
    }
} elseif ($page === 'messages') {
    require_once __DIR__ . '/app/messaging.php';
    $messageRecipientId = filter_input(INPUT_GET, 'with', FILTER_VALIDATE_INT);
    if ($messageRecipientId && !messaging_can_access_conversation($pdo, (int) $user['id'], $messageRecipientId)) {
        http_response_code(403);
        exit('Messages are available only to active, unblocked connections.');
    }
}

require __DIR__ . '/views/layout.php';
