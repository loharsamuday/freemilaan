<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

function is_https_request(): bool
{
    $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));
    if ($https !== '' && $https !== 'off' && $https !== '0') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto !== '') {
        $firstProto = trim(explode(',', $forwardedProto)[0]);
        if ($firstProto === 'https') {
            return true;
        }
    }
    if (strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''))) === 'on') {
        return true;
    }
    $cfVisitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
    if ($cfVisitor !== '' && preg_match('/"scheme"\s*:\s*"https"/i', $cfVisitor) === 1) {
        return true;
    }
    return false;
}

function enforce_production_https_and_headers(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    $isLocal = function_exists('db_is_local_environment') && db_is_local_environment();
    $isProduction = !$isLocal && (!defined('APP_ENV') || APP_ENV === 'production');

    if ($isProduction) {
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');
        @ini_set('log_errors', '1');
    }

    $isHttps = is_https_request();
    $forceHttps = defined('FORCE_HTTPS') ? (bool) FORCE_HTTPS : true;
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $isAcmeChallenge = stripos($requestUri, '/.well-known/') === 0;

    if ($isProduction && $forceHttps && !$isHttps && !$isAcmeChallenge && !headers_sent()) {
        $rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $validHost = preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})(?::\d{1,5})?\z/i', $rawHost) === 1;
        if ($validHost) {
            if (str_ends_with($rawHost, ':80')) {
                $rawHost = substr($rawHost, 0, -3);
            }
            $safeUri = str_replace(["\r", "\n", "\0"], '', $requestUri);
            if ($safeUri === '' || $safeUri[0] !== '/') {
                $safeUri = '/';
            }
            $safeUri = (string) preg_replace('#\A/+#', '/', $safeUri);
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $redirectStatus = in_array($method, ['GET', 'HEAD'], true) ? 301 : 308;
            header('Location: https://' . $rawHost . $safeUri, true, $redirectStatus);
            exit;
        }
    }

    if (!headers_sent()) {
        @header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');

        $csp = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
        ];
        if ($isHttps && !$isLocal) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            $csp[] = 'upgrade-insecure-requests';
        }
        header('Content-Security-Policy: ' . implode('; ', $csp));
    }
}

enforce_production_https_and_headers();

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = is_https_request();
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.use_trans_sid', '0');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Lax');
    @ini_set('session.cookie_secure', $https ? '1' : '0');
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
