<?php
declare(strict_types=1);

// Copy this file to a private untracked location (preferred: ../freemilan-private/deploy.local.php
// outside htdocs, OR config/deploy.local.php which is gitignored and denied by .htaccess).
// NEVER commit deploy.local.php or store real FTP passwords / GitHub tokens in Git or MySQL.

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

return [
    // Git & GitHub repository metadata (public URL or HTTPS clone URL, NO tokens/passwords!).
    'github_repo_url' => '',          // e.g. https://github.com/your-username/freemilaan.git
    'production_branch' => 'main',

    // Live site URL used for post-deployment HTTP verification tests.
    'live_site_url' => '',            // e.g. https://your-domain.infinityfreeapp.com

    // Local XAMPP site URL used for local diagnostics.
    'local_site_url' => 'http://localhost/shaadi',

    // Optional local direct FTP/FTPS deployment credentials (for FTP Connection Test / Deploy Now).
    // For GitHub Actions, store these as GitHub Repository Secrets instead:
    // FTP_HOST, FTP_USERNAME, FTP_PASSWORD, FTP_TARGET_DIR
    'ftp_host' => '',                 // Enter your hosting FTP hostname (e.g. ftp.example.com)
    'ftp_port' => 21,
    'ftp_protocol' => 'ftps',         // 'ftps' (recommended) or 'ftp'
    'ftp_username' => '',             // Enter your hosting FTP username
    'ftp_password' => '',             // Never commit!
    'ftp_target_dir' => '',           // e.g. /htdocs/ or /yourdomain.com/htdocs/ (verify in FTP client!)
    'ftp_passive' => true,
];
