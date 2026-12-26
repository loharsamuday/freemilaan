<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/schema_manager.php';

try {
    $pdo = db_connection();
} catch (Throwable) {
    $recovered = false;
    if (function_exists('db_is_local_environment') && db_is_local_environment()) {
        $createRes = DatabaseSchemaManager::tryCreateLocalDatabase();
        if (!empty($createRes['created'])) {
            try {
                $pdo = db_connection(true);
                $recovered = true;
            } catch (Throwable) {
                $recovered = false;
            }
        }
    }
    if (!$recovered) {
        http_response_code(503);
        exit('The service is temporarily unavailable. Check the database configuration and try again.');
    }
}

$schemaInitStatus = DatabaseSchemaManager::ensureInitialized($pdo);

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('error', 'Please sign in to continue.');
        redirect('./?page=login');
    }
    return $user;
}

function refresh_user(PDO $pdo, int $userId): ?array
{
    $statement = $pdo->prepare('SELECT id, full_name, email, role, status, session_version FROM users WHERE id = ?');
    $statement->execute([$userId]);
    $user = $statement->fetch();
    if (!$user || $user['status'] !== 'active'
        || (int) $user['session_version'] !== (int) ($_SESSION['user']['session_version'] ?? -1)) {
        unset($_SESSION['user']);
        return null;
    }
    $_SESSION['user'] = $user;
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
    return $user;
}

function require_moderator(): array
{
    $user = require_login();
    if (!in_array($user['role'], ['admin', 'moderator'], true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
    return $user;
}
