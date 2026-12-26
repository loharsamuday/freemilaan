<?php
declare(strict_types=1);

define('APP_NAME', 'FreeMilaan');

require_once __DIR__ . '/database.php';

if (!defined('APP_ENV')) {
    define('APP_ENV', getenv('APP_ENV') ?: (db_is_local_environment() ? 'development' : 'production'));
}
if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', rtrim(getenv('APP_BASE_URL') ?: '', '/'));
}

if (!defined('PROFILE_PHOTO_DIR')) {
    define(
        'PROFILE_PHOTO_DIR',
        getenv('FREEMILAN_PROFILE_PHOTO_DIR')
            ?: dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'profile-photos'
    );
}
if (!defined('PROFILE_PHOTO_MAX_BYTES')) {
    define('PROFILE_PHOTO_MAX_BYTES', 5 * 1024 * 1024);
}
if (!defined('PROFILE_PHOTO_MAX_COUNT')) {
    define('PROFILE_PHOTO_MAX_COUNT', 5);
}
if (!defined('PROFILE_PHOTO_OUTPUT_FORMAT')) {
    define('PROFILE_PHOTO_OUTPUT_FORMAT', strtolower(trim(getenv('PROFILE_PHOTO_OUTPUT_FORMAT') ?: 'auto')));
}
if (!defined('PROFILE_PHOTO_MAX_DIMENSION')) {
    define('PROFILE_PHOTO_MAX_DIMENSION', (int) (getenv('PROFILE_PHOTO_MAX_DIMENSION') ?: 1200));
}
if (!defined('PROFILE_PHOTO_AVIF_QUALITY')) {
    define('PROFILE_PHOTO_AVIF_QUALITY', (int) (getenv('PROFILE_PHOTO_AVIF_QUALITY') ?: 60));
}
if (!defined('PROFILE_PHOTO_AVIF_SPEED')) {
    define('PROFILE_PHOTO_AVIF_SPEED', (int) (getenv('PROFILE_PHOTO_AVIF_SPEED') ?: 8));
}
if (!defined('PROFILE_PHOTO_WEBP_QUALITY')) {
    define('PROFILE_PHOTO_WEBP_QUALITY', (int) (getenv('PROFILE_PHOTO_WEBP_QUALITY') ?: 78));
}
if (!defined('PASSWORD_RESET_EMAIL_ENABLED')) {
    define('PASSWORD_RESET_EMAIL_ENABLED', filter_var(getenv('PASSWORD_RESET_EMAIL_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN));
}
if (!defined('PASSWORD_RESET_FROM_EMAIL')) {
    define('PASSWORD_RESET_FROM_EMAIL', getenv('PASSWORD_RESET_FROM_EMAIL') ?: '');
}
if (!defined('PASSWORD_RESET_DEV_TOKEN_DISPLAY')) {
    define('PASSWORD_RESET_DEV_TOKEN_DISPLAY', filter_var(getenv('PASSWORD_RESET_DEV_TOKEN_DISPLAY') ?: 'false', FILTER_VALIDATE_BOOLEAN));
}
if (!defined('PASSWORD_RESET_TTL_MINUTES')) {
    define('PASSWORD_RESET_TTL_MINUTES', 30);
}
