<?php
declare(strict_types=1);

// Copy this file to a private location (preferred: ../freemilan-private/production.php
// outside the public htdocs directory, OR config/production.php which is denied by
// .htaccess and ignored by Git). Fill in your real InfinityFree database name and password.
// Never commit production.php or share real credentials publicly.

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

define('DB_HOST', 'sql307.infinityfree.com');
define('DB_PORT', 3306);
define('DB_NAME', 'if0_43782354_freemilaan');
define('DB_USER', 'if0_43782354');
define('DB_PASS', ''); // Paste your InfinityFree MySQL password here
define('DB_CHARSET', 'utf8mb4');

// Optional production overrides:
// define('APP_BASE_URL', 'https://your-domain.infinityfreeapp.com');
// define('FORCE_HTTPS', true); // Set false temporarily only before SSL is activated on your domain
// define('PROFILE_PHOTO_OUTPUT_FORMAT', 'webp'); // Faster on shared hosting CPUs
// define('PROFILE_PHOTO_DIR', __DIR__ . '/../uploads/profile-photos'); // Leave unset for auto-fallback (prefers ../freemilan-private/profile-photos, falls back to protected uploads/profile-photos on hosts like InfinityFree)
