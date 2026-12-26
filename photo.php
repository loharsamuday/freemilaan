<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

$sessionUser = current_user();
$viewer = $sessionUser ? refresh_user($pdo, (int) $sessionUser['id']) : null;
if (!$viewer) {
    $viewer = require_login();
}
$photoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$photoId) {
    http_response_code(404);
    exit;
}

$statement = $pdo->prepare(
    'SELECT ph.file_name, ph.mime_type, ph.user_id, ph.moderation_status,
            p.visibility, p.moderation_status AS profile_moderation_status, u.status
     FROM profile_photos ph
     JOIN profiles p ON p.user_id = ph.user_id
     JOIN users u ON u.id = ph.user_id
     WHERE ph.id = ?'
);
$statement->execute([$photoId]);
$photo = $statement->fetch();
$isOwner = $photo && (int) $photo['user_id'] === (int) $viewer['id'];
$isStaff = in_array($viewer['role'], ['admin', 'moderator'], true);
if (!$photo || (!$isStaff && $photo['status'] !== 'active')
    || (!$isOwner && !$isStaff && (
        $photo['visibility'] !== 'visible'
        || $photo['profile_moderation_status'] !== 'approved'
        || $photo['moderation_status'] !== 'approved'
    ))) {
    http_response_code(404);
    exit;
}

if (!$isOwner && !$isStaff) {
    $blocked = $pdo->prepare('SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
    $blocked->execute([$viewer['id'], $photo['user_id'], $photo['user_id'], $viewer['id']]);
    if ($blocked->fetchColumn()) {
        http_response_code(404);
        exit;
    }
}

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/avif' => 'avif',
];
if (!isset($allowedTypes[$photo['mime_type']])) {
    http_response_code(404);
    exit;
}

try {
    $path = profile_photo_path($photo['file_name']);
} catch (DomainException $exception) {
    error_log('FreeMilaan profile photo storage is unavailable.');
    http_response_code(404);
    exit;
}
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
$stream = $size !== false ? @fopen($path, 'rb') : false;
if ($size === false || $stream === false) {
    http_response_code(404);
    exit;
}

session_write_close();
header('Content-Type: ' . $photo['mime_type']);
header('Content-Length: ' . $size);
header('Content-Disposition: inline; filename="profile-photo.' . $allowedTypes[$photo['mime_type']] . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
fpassthru($stream);
fclose($stream);
