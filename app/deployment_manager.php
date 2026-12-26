<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/schema_manager.php';

class DeploymentManager
{
    private const EXCLUDED_PREFIXES = [
        '.git/',
        '.github/',
        '.vscode/',
        '.idea/',
        'logs/',
        'tests/',
        'scripts/',
        'node_modules/',
        'vendor/bin/',
        'uploads/db-backups/',
    ];

    private const EXCLUDED_EXACT = [
        '.gitignore',
        '.ftp-deploy-sync-state.json',
        'config/local.php',
        'config/production.php',
        'config/deploy.local.php',
    ];

    private const EXCLUDED_EXTENSIONS = [
        'log', 'bak', 'gz', 'tar', 'zip', 'md', 'bat', 'tmp',
    ];

    private const PROTECTED_REMOTE_PATHS = [
        'config/production.php',
        'config/local.php',
        'config/deploy.local.php',
        'uploads/.htaccess',
        'config/.htaccess',
        '.htaccess',
    ];

    private PDO $pdo;
    private string $projectRoot;

    public function __construct(PDO $pdo, ?string $projectRoot = null)
    {
        $this->pdo = $pdo;
        $this->projectRoot = rtrim($projectRoot ?? dirname(__DIR__), DIRECTORY_SEPARATOR);
    }

    public function isLocalHostAllowed(): bool
    {
        return function_exists('db_is_local_environment') && db_is_local_environment();
    }

    public function getProjectRoot(): string
    {
        return $this->projectRoot;
    }

    public static function releaseBackupDirectory(bool $requireWritable = false): string
    {
        $root = dirname(__DIR__);
        $candidates = [];
        $envDir = trim((string) (getenv('FREEMILAN_RELEASE_BACKUP_DIR') ?: ''));
        if ($envDir !== '') {
            $candidates[] = rtrim($envDir, DIRECTORY_SEPARATOR);
        }
        $candidates[] = dirname($root) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'release-backups';
        $candidates[] = dirname($root, 2) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'release-backups';
        $candidates[] = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'release-backups';

        foreach ($candidates as $candidate) {
            if (@is_dir($candidate)) {
                self::protectIfInsideRoot($candidate, $root);
                if (!$requireWritable || self::isWritableDir($candidate)) {
                    return $candidate;
                }
            } elseif ($requireWritable && @mkdir($candidate, 0700, true)) {
                self::protectIfInsideRoot($candidate, $root);
                return $candidate;
            }
        }

        $fallback = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'release-backups';
        if ($requireWritable && !@is_dir($fallback)) {
            @mkdir($fallback, 0700, true);
        }
        self::protectIfInsideRoot($fallback, $root);
        return $fallback;
    }

    private static function protectIfInsideRoot(string $dir, string $root): void
    {
        $normDir = str_replace('\\', '/', rtrim($dir, '\\/'));
        $normRoot = str_replace('\\', '/', rtrim($root, '\\/'));
        if (str_starts_with(strtolower($normDir), strtolower($normRoot))) {
            $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
            if (!@is_file($ht)) {
                @file_put_contents($ht, "Require all denied\n");
            }
        }
    }

    private static function isWritableDir(string $dir): bool
    {
        $probe = $dir . DIRECTORY_SEPARATOR . '.probe-' . bin2hex(random_bytes(5));
        $h = @fopen($probe, 'xb');
        if ($h === false) {
            return false;
        }
        fclose($h);
        @unlink($probe);
        return true;
    }

    public function getExcludedPatterns(): array
    {
        return array_merge(
            self::EXCLUDED_EXACT,
            self::EXCLUDED_PREFIXES,
            ['.env', '.env.*', 'uploads/* (keeps uploads/.htaccess)'],
            array_map(static fn(string $ext): string => '*.' . $ext, self::EXCLUDED_EXTENSIONS)
        );
    }

    public function isExcludedPath(string $relativePath): bool
    {
        $rel = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return true;
        }
        $lower = strtolower($rel);
        if (in_array($lower, self::EXCLUDED_EXACT, true)) {
            return true;
        }
        foreach (self::EXCLUDED_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }
        $base = basename($lower);
        if ($base === '.env' || str_starts_with($base, '.env.')) {
            return true;
        }
        if (str_starts_with($lower, 'uploads/') && $lower !== 'uploads/.htaccess' && $lower !== 'uploads/.gitkeep') {
            return true;
        }
        $ext = strtolower(pathinfo($lower, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, self::EXCLUDED_EXTENSIONS, true)) {
            return true;
        }
        return false;
    }

    private function loadRawDeployConfig(): array
    {
        $defaults = [
            'github_repo_url' => trim((string) (getenv('GITHUB_REPO_URL') ?: '')),
            'production_branch' => trim((string) (getenv('DEPLOY_BRANCH') ?: 'main')),
            'live_site_url' => rtrim(trim((string) (getenv('LIVE_SITE_URL') ?: '')), '/'),
            'local_site_url' => rtrim(trim((string) (getenv('LOCAL_SITE_URL') ?: 'http://localhost/shaadi')), '/'),
            'ftp_host' => trim((string) (getenv('FTP_HOST') ?: '')),
            'ftp_port' => (int) (getenv('FTP_PORT') ?: 21),
            'ftp_protocol' => strtolower(trim((string) (getenv('FTP_PROTOCOL') ?: 'ftps'))),
            'ftp_username' => trim((string) (getenv('FTP_USERNAME') ?: '')),
            'ftp_password' => (string) (getenv('FTP_PASSWORD') !== false ? getenv('FTP_PASSWORD') : ''),
            'ftp_target_dir' => trim((string) (getenv('FTP_TARGET_DIR') ?: '')),
            'ftp_passive' => true,
        ];

        $candidates = [];
        $envFile = trim((string) (getenv('FREEMILAN_DEPLOY_CONFIG') ?: ''));
        if ($envFile !== '') {
            $candidates[] = $envFile;
        }
        $candidates[] = dirname($this->projectRoot) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'deploy.local.php';
        $candidates[] = dirname($this->projectRoot, 2) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'deploy.local.php';
        $candidates[] = $this->projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'deploy.local.php';

        foreach ($candidates as $file) {
            if (@is_file($file) && @is_readable($file)) {
                $loaded = require $file;
                if (is_array($loaded)) {
                    foreach ($defaults as $k => $v) {
                        if (array_key_exists($k, $loaded) && $loaded[$k] !== null) {
                            $defaults[$k] = $loaded[$k];
                        }
                    }
                    $defaults['_config_source'] = basename(dirname($file)) . '/' . basename($file);
                }
                break;
            }
        }

        if ($defaults['ftp_port'] < 1 || $defaults['ftp_port'] > 65535) {
            $defaults['ftp_port'] = 21;
        }
        if (!in_array($defaults['ftp_protocol'], ['ftps', 'ftp'], true)) {
            $defaults['ftp_protocol'] = 'ftps';
        }
        if ($defaults['ftp_target_dir'] !== '') {
            $defaults['ftp_target_dir'] = '/' . trim(str_replace('\\', '/', $defaults['ftp_target_dir']), '/') . '/';
            if ($defaults['ftp_target_dir'] === '//') {
                $defaults['ftp_target_dir'] = '/';
            }
        }
        return $defaults;
    }

    public function getPublicDeployConfig(): array
    {
        $raw = $this->loadRawDeployConfig();
        $hasPassword = $raw['ftp_password'] !== '';
        $isConfigured = $raw['ftp_host'] !== '' && $raw['ftp_username'] !== '' && $hasPassword && $raw['ftp_target_dir'] !== '';
        return [
            'github_repo_url' => $raw['github_repo_url'],
            'production_branch' => $raw['production_branch'] ?: 'main',
            'live_site_url' => $raw['live_site_url'],
            'local_site_url' => $raw['local_site_url'],
            'ftp_host' => $raw['ftp_host'],
            'ftp_port' => (int) $raw['ftp_port'],
            'ftp_protocol' => $raw['ftp_protocol'],
            'ftp_username' => $raw['ftp_username'],
            'ftp_password_configured' => $hasPassword,
            'ftp_target_dir' => $raw['ftp_target_dir'],
            'ftp_passive' => !empty($raw['ftp_passive']),
            'ftp_configured' => $isConfigured,
            'config_source' => $raw['_config_source'] ?? 'Environment variables / not configured',
        ];
    }

    private function findGitBinary(): ?string
    {
        if (!$this->isLocalHostAllowed() || !function_exists('proc_open')) {
            return null;
        }
        $candidates = [
            'C:\\Program Files\\Git\\cmd\\git.exe',
            'C:\\Program Files (x86)\\Git\\cmd\\git.exe',
            'git',
        ];
        foreach ($candidates as $bin) {
            if ($bin !== 'git' && !@is_file($bin)) {
                continue;
            }
            $res = $this->runProcess([$bin, '--version']);
            if ($res['exit'] === 0) {
                return $bin;
            }
        }
        return null;
    }

    private function runProcess(array $cmd, int $timeoutSec = 25, array $extraEnv = []): array
    {
        if (!function_exists('proc_open')) {
            return ['exit' => -1, 'stdout' => '', 'stderr' => 'proc_open is disabled.'];
        }
        $env = $extraEnv ? array_merge(getenv(), $extraEnv) : null;
        $pipes = [];
        $proc = @proc_open(
            $cmd,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->projectRoot,
            $env
        );
        if (!is_resource($proc)) {
            return ['exit' => -1, 'stdout' => '', 'stderr' => 'Could not start process.'];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = time();
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                break;
            }
            if ((time() - $start) > $timeoutSec) {
                proc_terminate($proc);
                $stderr .= "\nProcess timed out after {$timeoutSec}s.";
                break;
            }
            usleep(20000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        return ['exit' => $exit, 'stdout' => trim($stdout), 'stderr' => trim($stderr)];
    }

    public function getGitStatus(): array
    {
        if (!$this->isLocalHostAllowed()) {
            return [
                'available' => false,
                'initialized' => false,
                'reason' => 'Git commands are disabled on online hosting (InfinityFree does not support server-side Git/SSH).',
                'branch' => null,
                'current_commit' => null,
                'remote_url' => null,
                'remote_connected' => false,
                'clean' => null,
            ];
        }

        $git = $this->findGitBinary();
        if ($git === null) {
            return [
                'available' => false,
                'initialized' => false,
                'reason' => 'Git CLI was not found on this Windows machine. Install Git from git-scm.com.',
                'branch' => null,
                'current_commit' => null,
                'remote_url' => null,
                'remote_connected' => false,
                'clean' => null,
            ];
        }

        $ver = $this->runProcess([$git, '--version']);
        $isRepo = @is_dir($this->projectRoot . DIRECTORY_SEPARATOR . '.git');
        if (!$isRepo) {
            return [
                'available' => true,
                'git_version' => $ver['stdout'],
                'initialized' => false,
                'reason' => 'Git is installed, but this project directory is not yet initialized. Follow Page 2: Git Setup Guide.',
                'branch' => null,
                'current_commit' => null,
                'remote_url' => null,
                'remote_connected' => false,
                'clean' => null,
            ];
        }

        $branch = $this->runProcess([$git, 'rev-parse', '--abbrev-ref', 'HEAD']);
        $commit = $this->runProcess([$git, 'log', '-1', '--format=%H|%h|%s|%ci']);
        $remote = $this->runProcess([$git, 'remote', 'get-url', 'origin']);
        $porcelain = $this->runProcess([$git, 'status', '--porcelain=v1']);

        $commitInfo = null;
        if ($commit['exit'] === 0 && $commit['stdout'] !== '') {
            $parts = explode('|', $commit['stdout'], 4);
            $commitInfo = [
                'full' => $parts[0] ?? '',
                'short' => $parts[1] ?? '',
                'message' => $parts[2] ?? '',
                'date' => $parts[3] ?? '',
            ];
        }

        $remoteUrl = $remote['exit'] === 0 ? $this->scrubUrlCredentials($remote['stdout']) : null;
        $statusLines = $porcelain['exit'] === 0 && $porcelain['stdout'] !== ''
            ? array_filter(explode("\n", str_replace("\r\n", "\n", $porcelain['stdout'])))
            : [];

        return [
            'available' => true,
            'git_version' => $ver['stdout'],
            'initialized' => true,
            'reason' => null,
            'branch' => $branch['exit'] === 0 ? $branch['stdout'] : null,
            'current_commit' => $commitInfo,
            'remote_url' => $remoteUrl,
            'remote_connected' => $remoteUrl !== null && $remoteUrl !== '',
            'clean' => count($statusLines) === 0,
            'raw_change_count' => count($statusLines),
        ];
    }

    private function scrubUrlCredentials(string $url): string
    {
        return preg_replace('#^(https?://)[^@/]+@#i', '$1', $url) ?? $url;
    }

    public function getLastDeployedRecord(): ?array
    {
        try {
            $stmt = $this->pdo->query(
                "SELECT id, deploy_key, method, branch, commit_sha, status, summary, files_added, files_modified,
                        files_deleted, files_uploaded, backup_file, error_message, duration_ms, created_at
                 FROM deployment_logs
                 WHERE method IN ('manual_ftp', 'git_push', 'rollback') AND status IN ('success', 'partial')
                 ORDER BY id DESC LIMIT 1"
            );
            $row = $stmt ? $stmt->fetch() : false;
            return $row ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    public function getPendingChanges(): array
    {
        $git = $this->getGitStatus();
        $config = $this->getPublicDeployConfig();
        $targetDir = $config['ftp_target_dir'] !== '' ? $config['ftp_target_dir'] : '/<SET_FTP_TARGET_DIR>/';
        $lastDeployed = $this->getLastDeployedRecord();
        $lastCommitSha = $lastDeployed['commit_sha'] ?? null;

        $added = [];
        $modified = [];
        $deleted = [];
        $excluded = [];
        $conflicts = [];
        $sourceMode = 'none';

        $gitBin = $git['initialized'] ? $this->findGitBinary() : null;
        if ($gitBin !== null) {
            $sourceMode = 'git';
            $seen = [];

            // 1. Committed diff since last deployed commit (if valid).
            if ($lastCommitSha && preg_match('/\A[a-f0-9]{7,40}\z/', $lastCommitSha)) {
                $diff = $this->runProcess([$gitBin, 'diff', '--name-status', $lastCommitSha, 'HEAD']);
                if ($diff['exit'] === 0 && $diff['stdout'] !== '') {
                    foreach (explode("\n", str_replace("\r\n", "\n", $diff['stdout'])) as $line) {
                        $line = trim($line);
                        if ($line === '') {
                            continue;
                        }
                        $parts = preg_split('/\t+/', $line);
                        $code = strtoupper($parts[0][0] ?? 'M');
                        $rel = str_replace('\\', '/', $code === 'R' ? ($parts[2] ?? $parts[1] ?? '') : ($parts[1] ?? ''));
                        if ($rel === '') {
                            continue;
                        }
                        $seen[$rel] = ['code' => $code, 'committed' => true];
                    }
                }
            }

            // 2. Working tree uncommitted/untracked changes.
            $porcelain = $this->runProcess([$gitBin, 'status', '--porcelain=v1', '-uall']);
            if ($porcelain['exit'] === 0 && $porcelain['stdout'] !== '') {
                foreach (explode("\n", str_replace("\r\n", "\n", $porcelain['stdout'])) as $line) {
                    if (strlen($line) < 4) {
                        continue;
                    }
                    $xy = substr($line, 0, 2);
                    $rel = trim(substr($line, 3));
                    if (str_contains($rel, ' -> ')) {
                        $rel = trim(explode(' -> ', $rel, 2)[1]);
                    }
                    $rel = str_replace('\\', '/', trim($rel, '"'));
                    if (in_array($xy, ['UU', 'AA', 'DD', 'AU', 'UA', 'DU', 'UD'], true)) {
                        $conflicts[] = $rel;
                    }
                    $code = str_contains($xy, '?') || str_contains($xy, 'A') ? 'A' : (str_contains($xy, 'D') ? 'D' : 'M');
                    $seen[$rel] = ['code' => $code, 'committed' => false];
                }
            }

            // 3. If never deployed yet and working tree is clean, list tracked files as pending initial deploy.
            if (!$seen && !$lastCommitSha) {
                $tracked = $this->runProcess([$gitBin, 'ls-files']);
                if ($tracked['exit'] === 0 && $tracked['stdout'] !== '') {
                    foreach (explode("\n", str_replace("\r\n", "\n", $tracked['stdout'])) as $rel) {
                        $rel = str_replace('\\', '/', trim($rel));
                        if ($rel !== '') {
                            $seen[$rel] = ['code' => 'A', 'committed' => true];
                        }
                    }
                }
            }

            ksort($seen);
            foreach ($seen as $rel => $meta) {
                $full = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $size = @is_file($full) ? (int) (filesize($full) ?: 0) : 0;
                $entry = [
                    'path' => $rel,
                    'remote_path' => $targetDir . ltrim($rel, '/'),
                    'size' => $size,
                    'committed' => $meta['committed'],
                ];
                if ($this->isExcludedPath($rel)) {
                    $entry['action'] = 'exclude';
                    $excluded[] = $entry;
                } elseif ($meta['code'] === 'A') {
                    $entry['action'] = 'upload_new';
                    $added[] = $entry;
                } elseif ($meta['code'] === 'D') {
                    $entry['action'] = 'delete_opt_in';
                    $deleted[] = $entry;
                } else {
                    $entry['action'] = 'upload_modify';
                    $modified[] = $entry;
                }
            }
        } else {
            // Honest filesystem inventory fallback when Git is not initialized yet.
            $sourceMode = $this->isLocalHostAllowed() ? 'filesystem_scan' : 'unavailable_online';
            if ($this->isLocalHostAllowed()) {
                foreach ($this->scanProjectFiles() as $rel) {
                    $full = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $entry = [
                        'path' => $rel,
                        'remote_path' => $targetDir . ltrim($rel, '/'),
                        'size' => @is_file($full) ? (int) (filesize($full) ?: 0) : 0,
                        'committed' => false,
                    ];
                    if ($this->isExcludedPath($rel)) {
                        $entry['action'] = 'exclude';
                        $excluded[] = $entry;
                    } else {
                        $entry['action'] = 'upload_new';
                        $added[] = $entry;
                    }
                }
            }
        }

        return [
            'source_mode' => $sourceMode,
            'git_initialized' => $git['initialized'],
            'branch' => $git['branch'],
            'current_commit' => $git['current_commit'],
            'last_deployed_commit' => $lastCommitSha,
            'added' => $added,
            'modified' => $modified,
            'deleted' => $deleted,
            'excluded' => $excluded,
            'conflicts' => $conflicts,
            'counts' => [
                'pending' => count($added) + count($modified) + count($deleted),
                'added' => count($added),
                'modified' => count($modified),
                'deleted' => count($deleted),
                'excluded' => count($excluded),
                'conflicts' => count($conflicts),
            ],
        ];
    }

    private function scanProjectFiles(): array
    {
        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->projectRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            /** @var SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($this->projectRoot) + 1));
            if (str_starts_with($rel, '.git/')) {
                continue;
            }
            $files[] = $rel;
            if (count($files) >= 5000) {
                break;
            }
        }
        sort($files);
        return $files;
    }

    private function openFtpConnection(array $cfg): array
    {
        if (!extension_loaded('ftp')) {
            return ['ok' => false, 'error' => 'PHP FTP extension is disabled on this server.'];
        }
        if ($cfg['ftp_host'] === '' || $cfg['ftp_username'] === '' || $cfg['ftp_password'] === '' || $cfg['ftp_target_dir'] === '') {
            return ['ok' => false, 'error' => 'FTP credentials are not configured yet. Copy config/deploy.example.php to deploy.local.php (or set environment variables).'];
        }

        $conn = false;
        $protocolUsed = $cfg['ftp_protocol'];
        if ($cfg['ftp_protocol'] === 'ftps' && function_exists('ftp_ssl_connect')) {
            $conn = @ftp_ssl_connect($cfg['ftp_host'], (int) $cfg['ftp_port'], 15);
            if ($conn === false) {
                return ['ok' => false, 'error' => 'FTPS SSL connection failed. Verify FTP_HOST/port or switch protocol to ftp if your host requires plain FTP.'];
            }
        } else {
            $protocolUsed = 'ftp';
            $conn = @ftp_connect($cfg['ftp_host'], (int) $cfg['ftp_port'], 15);
            if ($conn === false) {
                return ['ok' => false, 'error' => 'Could not connect to FTP host ' . $cfg['ftp_host'] . ':' . (int) $cfg['ftp_port'] . '.'];
            }
        }

        if (!@ftp_login($conn, $cfg['ftp_username'], $cfg['ftp_password'])) {
            @ftp_close($conn);
            return ['ok' => false, 'error' => 'FTP login failed. Check FTP_USERNAME and FTP_PASSWORD.'];
        }
        @ftp_pasv($conn, !empty($cfg['ftp_passive']));
        return ['ok' => true, 'conn' => $conn, 'protocol' => $protocolUsed];
    }

    public function testFtpConnection(array $overrides = []): array
    {
        $cfg = $this->loadRawDeployConfig();
        if ($overrides) {
            if (array_key_exists('ftp_host', $overrides)) {
                $host = trim((string) $overrides['ftp_host']);
                if ($host !== '' && preg_match('/\A[a-zA-Z0-9.-]{1,120}\z/', $host) !== 1) {
                    return ['connected' => false, 'configured' => false, 'message' => 'Enter a valid FTP hostname (for example: ftp.example.com).'];
                }
                $cfg['ftp_host'] = $host;
            }
            if (array_key_exists('ftp_port', $overrides)) {
                $port = (int) $overrides['ftp_port'];
                $cfg['ftp_port'] = ($port >= 1 && $port <= 65535) ? $port : 21;
            }
            if (array_key_exists('ftp_protocol', $overrides)) {
                $proto = strtolower(trim((string) $overrides['ftp_protocol']));
                if (in_array($proto, ['ftps', 'ftp'], true)) {
                    $cfg['ftp_protocol'] = $proto;
                }
            }
            if (array_key_exists('ftp_username', $overrides)) {
                $user = trim((string) $overrides['ftp_username']);
                if ($user !== '' && preg_match('/[\x00-\x1f\x7f]/', $user) === 1) {
                    return ['connected' => false, 'configured' => false, 'message' => 'FTP username contains invalid control characters.'];
                }
                $cfg['ftp_username'] = $user;
            }
            if (array_key_exists('ftp_password', $overrides)) {
                $pass = (string) $overrides['ftp_password'];
                if ($pass !== '') {
                    $cfg['ftp_password'] = $pass;
                }
            }
            if (array_key_exists('ftp_target_dir', $overrides)) {
                $targetDir = trim((string) $overrides['ftp_target_dir']);
                if ($targetDir !== '') {
                    if (str_contains($targetDir, '..') || preg_match('/[\x00-\x1f\x7f]/', $targetDir) === 1) {
                        return ['connected' => false, 'configured' => false, 'message' => 'Invalid FTP remote directory path.'];
                    }
                    $targetDir = '/' . trim(str_replace('\\', '/', $targetDir), '/') . '/';
                    $cfg['ftp_target_dir'] = $targetDir === '//' ? '/' : $targetDir;
                } else {
                    $cfg['ftp_target_dir'] = '';
                }
            }
            if (array_key_exists('ftp_passive', $overrides)) {
                $cfg['ftp_passive'] = !empty($overrides['ftp_passive']);
            }
        }
        if ($cfg['ftp_host'] === '' || $cfg['ftp_username'] === '' || $cfg['ftp_password'] === '' || $cfg['ftp_target_dir'] === '') {
            return [
                'connected' => false,
                'configured' => false,
                'message' => 'Enter FTP hostname, username, password, and remote directory first (then save or test).',
            ];
        }
        $opened = $this->openFtpConnection($cfg);
        if (!$opened['ok']) {
            return ['connected' => false, 'configured' => true, 'message' => $opened['error']];
        }
        $conn = $opened['conn'];
        $pwd = @ftp_pwd($conn) ?: '/';
        $targetExists = @ftp_chdir($conn, $cfg['ftp_target_dir']);
        $entries = $targetExists ? (@ftp_nlist($conn, '.') ?: []) : [];
        @ftp_close($conn);

        return [
            'connected' => true,
            'configured' => true,
            'protocol' => $opened['protocol'],
            'host' => $cfg['ftp_host'],
            'root_dir' => $pwd,
            'target_dir' => $cfg['ftp_target_dir'],
            'target_exists' => $targetExists,
            'sample_entries' => array_slice(array_map('basename', $entries), 0, 12),
            'message' => $targetExists
                ? 'FTP connected and verified target directory ' . $cfg['ftp_target_dir']
                : 'FTP connected, but target directory ' . $cfg['ftp_target_dir'] . ' was not found. Double-check FTP_TARGET_DIR.',
        ];
    }

    public function createReleaseBackup(string $label = 'manual'): array
    {
        if (!class_exists('PharData')) {
            throw new DomainException('PHP PharData extension is unavailable to create release archives.');
        }
        $dir = self::releaseBackupDirectory(true);
        $safeLabel = preg_replace('/[^a-zA-Z0-9_-]/', '', $label) ?: 'manual';
        $tarName = 'freemilaan-release-' . gmdate('Ymd-His') . '-' . $safeLabel . '-' . bin2hex(random_bytes(3)) . '.tar';
        $tarPath = $dir . DIRECTORY_SEPARATOR . $tarName;
        $gzPath = $tarPath . '.gz';

        $phar = new PharData($tarPath);
        $count = 0;
        foreach ($this->scanProjectFiles() as $rel) {
            if ($this->isExcludedPath($rel)) {
                continue;
            }
            $full = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (@is_file($full) && @is_readable($full)) {
                $phar->addFile($full, $rel);
                $count++;
            }
        }
        unset($phar);

        $pharGz = new PharData($tarPath);
        $pharGz->compress(Phar::GZ);
        unset($pharGz);
        @unlink($tarPath);

        if (!@is_file($gzPath)) {
            throw new DomainException('Could not finalize compressed release backup.');
        }

        return [
            'file_name' => basename($gzPath),
            'size' => (int) (filesize($gzPath) ?: 0),
            'files' => $count,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];
    }

    public function listReleaseBackups(): array
    {
        $dir = self::releaseBackupDirectory(false);
        if (!@is_dir($dir)) {
            return [];
        }
        $items = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (!preg_match('/\Afreemilaan-release-\d{8}-\d{6}-[a-zA-Z0-9_-]+-[a-f0-9]{6}\.tar\.gz\z/', $name)) {
                continue;
            }
            $full = $dir . DIRECTORY_SEPARATOR . $name;
            if (!@is_file($full)) {
                continue;
            }
            $items[] = [
                'file_name' => $name,
                'size' => (int) (filesize($full) ?: 0),
                'created_at' => gmdate('Y-m-d H:i:s', (int) (filemtime($full) ?: time())),
            ];
        }
        usort($items, static fn(array $a, array $b): int => strcmp($b['file_name'], $a['file_name']));
        return $items;
    }

    public function resolveReleaseBackupPath(string $fileName): ?string
    {
        if (!preg_match('/\Afreemilaan-release-\d{8}-\d{6}-[a-zA-Z0-9_-]+-[a-f0-9]{6}\.tar\.gz\z/', $fileName)) {
            return null;
        }
        $dir = realpath(self::releaseBackupDirectory(false));
        if ($dir === false) {
            return null;
        }
        $full = realpath($dir . DIRECTORY_SEPARATOR . $fileName);
        if ($full === false || !@is_file($full)) {
            return null;
        }
        $match = DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp(dirname($full), $dir) === 0
            : strcmp(dirname($full), $dir) === 0;
        return $match ? $full : null;
    }

    public function getGitIdentity(): array
    {
        $git = $this->findGitBinary();
        if ($git === null || !@is_dir($this->projectRoot . DIRECTORY_SEPARATOR . '.git')) {
            return ['name' => '', 'email' => ''];
        }
        $name = $this->runProcess([$git, 'config', '--get', 'user.name']);
        $email = $this->runProcess([$git, 'config', '--get', 'user.email']);
        return [
            'name' => $name['exit'] === 0 ? $name['stdout'] : '',
            'email' => $email['exit'] === 0 ? $email['stdout'] : '',
        ];
    }

    public function saveDeployConfig(array $input): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Saving deployment credentials via the web UI is only permitted on local XAMPP.');
        }

        $existing = $this->loadRawDeployConfig();
        $repoUrl = trim((string) ($input['github_repo_url'] ?? $existing['github_repo_url']));
        if ($repoUrl !== '') {
            $repoUrl = $this->validateRepoUrl($repoUrl);
        }

        $branch = trim((string) ($input['production_branch'] ?? $existing['production_branch']));
        if ($branch === '') {
            $branch = 'main';
        }
        if (!$this->isValidBranchName($branch)) {
            throw new DomainException('Enter a valid Git branch name (for example: main).');
        }

        $liveUrl = rtrim(trim((string) ($input['live_site_url'] ?? $existing['live_site_url'])), '/');
        if ($liveUrl !== '' && !$this->isValidHttpUrl($liveUrl)) {
            throw new DomainException('Enter a valid Live Website URL starting with http:// or https://.');
        }

        $localUrl = rtrim(trim((string) ($input['local_site_url'] ?? $existing['local_site_url'])), '/');
        if ($localUrl !== '' && !$this->isValidHttpUrl($localUrl)) {
            throw new DomainException('Enter a valid Local Website URL starting with http:// or https://.');
        }

        $ftpHost = trim((string) ($input['ftp_host'] ?? $existing['ftp_host']));
        if ($ftpHost !== '' && preg_match('/\A[a-zA-Z0-9.-]{1,120}\z/', $ftpHost) !== 1) {
            throw new DomainException('Enter a valid FTP hostname (for example: ftp.example.com).');
        }

        $ftpPort = (int) ($input['ftp_port'] ?? $existing['ftp_port']);
        if ($ftpPort < 1 || $ftpPort > 65535) {
            $ftpPort = 21;
        }

        $ftpProtocol = strtolower(trim((string) ($input['ftp_protocol'] ?? $existing['ftp_protocol'])));
        if (!in_array($ftpProtocol, ['ftps', 'ftp'], true)) {
            $ftpProtocol = 'ftps';
        }

        $ftpUser = trim((string) ($input['ftp_username'] ?? $existing['ftp_username']));
        if ($ftpUser !== '' && preg_match('/[\x00-\x1f\x7f]/', $ftpUser) === 1) {
            throw new DomainException('FTP username contains invalid control characters.');
        }

        $rawPass = $input['ftp_password'] ?? '';
        $ftpPass = (is_string($rawPass) && $rawPass !== '') ? $rawPass : (string) $existing['ftp_password'];

        $targetDir = trim((string) ($input['ftp_target_dir'] ?? $existing['ftp_target_dir']));
        if ($targetDir !== '') {
            if (str_contains($targetDir, '..') || preg_match('/[\x00-\x1f\x7f]/', $targetDir) === 1) {
                throw new DomainException('Invalid FTP remote directory path.');
            }
            $targetDir = '/' . trim(str_replace('\\', '/', $targetDir), '/') . '/';
            if ($targetDir === '//') {
                $targetDir = '/';
            }
        }

        $configData = [
            'github_repo_url' => $repoUrl,
            'production_branch' => $branch,
            'live_site_url' => $liveUrl,
            'local_site_url' => $localUrl !== '' ? $localUrl : 'http://localhost/shaadi',
            'ftp_host' => $ftpHost,
            'ftp_port' => $ftpPort,
            'ftp_protocol' => $ftpProtocol,
            'ftp_username' => $ftpUser,
            'ftp_password' => $ftpPass,
            'ftp_target_dir' => $targetDir,
            'ftp_passive' => !empty($input['ftp_passive']) || !array_key_exists('ftp_passive', $input),
        ];

        $targetFile = $this->writeDeployConfigFile($configData);

        return [
            'saved' => true,
            'config_source' => basename(dirname($targetFile)) . '/' . basename($targetFile),
            'config' => $this->getPublicDeployConfig(),
        ];
    }

    public function clearDeployConfig(): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Clearing deployment credentials via the web UI is only permitted on local XAMPP.');
        }

        $existing = $this->loadRawDeployConfig();
        $configData = [
            'github_repo_url' => $existing['github_repo_url'],
            'production_branch' => $existing['production_branch'] ?: 'main',
            'live_site_url' => '',
            'local_site_url' => $existing['local_site_url'] ?: 'http://localhost/shaadi',
            'ftp_host' => '',
            'ftp_port' => 21,
            'ftp_protocol' => 'ftps',
            'ftp_username' => '',
            'ftp_password' => '',
            'ftp_target_dir' => '',
            'ftp_passive' => true,
        ];

        $targetFile = $this->writeDeployConfigFile($configData);

        return [
            'cleared' => true,
            'config_source' => basename(dirname($targetFile)) . '/' . basename($targetFile),
            'config' => $this->getPublicDeployConfig(),
        ];
    }

    private function writeDeployConfigFile(array $configData): string
    {
        $targetFile = $this->resolveWritableDeployConfigPath();
        $phpCode = "<?php\n"
            . "declare(strict_types=1);\n\n"
            . "if (PHP_SAPI !== 'cli' && isset(\$_SERVER['SCRIPT_FILENAME']) && realpath(\$_SERVER['SCRIPT_FILENAME']) === __FILE__) {\n"
            . "    http_response_code(403);\n"
            . "    exit('Forbidden');\n"
            . "}\n\n"
            . 'return ' . var_export($configData, true) . ";\n";

        $tmpFile = $targetFile . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmpFile, $phpCode, LOCK_EX) === false) {
            throw new DomainException('Could not save deployment configuration file. Check directory write permissions.');
        }
        @chmod($tmpFile, 0600);
        if (!@rename($tmpFile, $targetFile)) {
            @unlink($tmpFile);
            throw new DomainException('Could not finalize deployment configuration file.');
        }
        @chmod($targetFile, 0600);
        return $targetFile;
    }

    private function resolveWritableDeployConfigPath(): string
    {
        $envFile = trim((string) (getenv('FREEMILAN_DEPLOY_CONFIG') ?: ''));
        if ($envFile !== '') {
            $parent = dirname($envFile);
            if (!@is_dir($parent)) {
                @mkdir($parent, 0700, true);
            }
            return $envFile;
        }
        $privateDir = dirname($this->projectRoot) . DIRECTORY_SEPARATOR . 'freemilan-private';
        if ((@is_dir($privateDir) && self::isWritableDir($privateDir)) || @mkdir($privateDir, 0700, true)) {
            return $privateDir . DIRECTORY_SEPARATOR . 'deploy.local.php';
        }
        return $this->projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'deploy.local.php';
    }

    public function gitInitializeAndConfigure(array $input): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Git setup is only available on local XAMPP.');
        }
        $git = $this->findGitBinary();
        if ($git === null) {
            throw new DomainException('Git CLI was not found on this PC. Install Git from git-scm.com first.');
        }

        $name = trim((string) ($input['git_user_name'] ?? ''));
        $email = trim((string) ($input['git_user_email'] ?? ''));
        $repoUrl = trim((string) ($input['github_repo_url'] ?? ''));
        $branch = trim((string) ($input['production_branch'] ?? 'main')) ?: 'main';

        if ($name === '' || mb_strlen($name) > 100 || str_starts_with($name, '-') || preg_match('/[\x00-\x1f\x7f]/', $name) === 1) {
            throw new DomainException('Enter a valid Git User Name.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid Git Email address.');
        }
        if (!$this->isValidBranchName($branch)) {
            throw new DomainException('Enter a valid branch name (for example: main).');
        }
        if ($repoUrl !== '') {
            $repoUrl = $this->validateRepoUrl($repoUrl);
        }

        $steps = [];
        if (!@is_dir($this->projectRoot . DIRECTORY_SEPARATOR . '.git')) {
            $initRes = $this->runProcess([$git, 'init', '-b', $branch]);
            if ($initRes['exit'] !== 0) {
                $initRes = $this->runProcess([$git, 'init']);
                if ($initRes['exit'] !== 0) {
                    throw new DomainException('git init failed: ' . $this->scrubSecrets($initRes['stderr'] ?: $initRes['stdout']));
                }
                $this->runProcess([$git, 'branch', '-M', $branch]);
            }
            $steps[] = 'Initialized Git repository on branch "' . $branch . '".';
        } else {
            $steps[] = 'Git repository already initialized.';
        }

        $rName = $this->runProcess([$git, 'config', 'user.name', $name]);
        $rEmail = $this->runProcess([$git, 'config', 'user.email', $email]);
        if ($rName['exit'] !== 0 || $rEmail['exit'] !== 0) {
            throw new DomainException('Could not save Git user.name / user.email.');
        }
        $steps[] = 'Saved Git identity (' . $name . ' <' . $email . '>).';

        if ($repoUrl !== '') {
            $hasOrigin = $this->runProcess([$git, 'remote', 'get-url', 'origin']);
            $rRemote = $hasOrigin['exit'] === 0
                ? $this->runProcess([$git, 'remote', 'set-url', 'origin', $repoUrl])
                : $this->runProcess([$git, 'remote', 'add', 'origin', $repoUrl]);
            if ($rRemote['exit'] !== 0) {
                throw new DomainException('Could not configure origin remote: ' . $this->scrubSecrets($rRemote['stderr']));
            }
            $steps[] = 'Connected remote "origin" → ' . $repoUrl;
            $this->saveDeployConfig(['github_repo_url' => $repoUrl, 'production_branch' => $branch]);
        } else {
            $this->saveDeployConfig(['production_branch' => $branch]);
        }

        return [
            'success' => true,
            'steps' => $steps,
            'git' => $this->getGitStatus(),
        ];
    }

    public function gitCommitAll(string $message, ?int $userId = null): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Git commit is only available on local XAMPP.');
        }
        $git = $this->findGitBinary();
        if ($git === null || !@is_dir($this->projectRoot . DIRECTORY_SEPARATOR . '.git')) {
            throw new DomainException('Initialize Git first in Step 1 above.');
        }
        $cleanMsg = trim($message);
        if ($cleanMsg === '' || mb_strlen($cleanMsg) > 200 || preg_match('/[\x00-\x1f\x7f]/', $cleanMsg) === 1) {
            throw new DomainException('Enter a short commit message (1–200 characters).');
        }
        if (!@is_file($this->projectRoot . DIRECTORY_SEPARATOR . '.gitignore')) {
            throw new DomainException('.gitignore is missing — aborting commit to prevent exposing local secret files.');
        }

        $addRes = $this->runProcess([$git, 'add', '-A']);
        if ($addRes['exit'] !== 0) {
            throw new DomainException('git add failed: ' . $this->scrubSecrets($addRes['stderr']));
        }

        // Extra safeguard: never allow secret config files to be committed even if .gitignore were edited.
        $stagedRes = $this->runProcess([$git, 'diff', '--cached', '--name-only']);
        $stagedFiles = $stagedRes['exit'] === 0 && $stagedRes['stdout'] !== ''
            ? array_filter(array_map('trim', explode("\n", str_replace("\r\n", "\n", $stagedRes['stdout']))))
            : [];
        $blocked = [];
        foreach ($stagedFiles as $file) {
            $lower = strtolower(str_replace('\\', '/', $file));
            if (in_array($lower, ['config/local.php', 'config/production.php', 'config/deploy.local.php'], true)
                || basename($lower) === '.env' || str_starts_with(basename($lower), '.env.')) {
                $this->runProcess([$git, 'reset', 'HEAD', '--', $file]);
                $blocked[] = $file;
            }
        }
        if ($blocked) {
            throw new DomainException('Unstaged secret file(s) for safety: ' . implode(', ', $blocked) . '. Fix .gitignore and retry.');
        }
        if (!$stagedFiles) {
            return ['success' => true, 'committed' => false, 'message' => 'Nothing new to commit (working tree already clean).', 'git' => $this->getGitStatus()];
        }

        $commitRes = $this->runProcess([$git, 'commit', '-m', $cleanMsg]);
        if ($commitRes['exit'] !== 0) {
            throw new DomainException('git commit failed: ' . $this->scrubSecrets($commitRes['stderr'] ?: $commitRes['stdout']));
        }

        return [
            'success' => true,
            'committed' => true,
            'files_staged' => count($stagedFiles),
            'message' => 'Committed ' . count($stagedFiles) . ' file(s): "' . $cleanMsg . '".',
            'git' => $this->getGitStatus(),
        ];
    }

    public function gitPushProduction(string $expectedBranch = 'main', ?int $userId = null, string $oneTimeToken = ''): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Git push is only available in your local XAMPP environment.');
        }
        if (!$this->isValidBranchName($expectedBranch)) {
            throw new DomainException('Invalid branch name.');
        }
        $gitStatus = $this->getGitStatus();
        if (!$gitStatus['initialized']) {
            throw new DomainException('Git repository is not initialized yet. Complete Step 1 above.');
        }
        if ($gitStatus['current_commit'] === null) {
            throw new DomainException('Create your first commit before pushing to GitHub.');
        }
        if ($gitStatus['branch'] !== $expectedBranch) {
            throw new DomainException('Switch to the production branch "' . $expectedBranch . '" before pushing (current: "' . ($gitStatus['branch'] ?? 'unknown') . '").');
        }
        if (!$gitStatus['clean']) {
            throw new DomainException('You have uncommitted changes. Commit all changes before pushing to GitHub.');
        }
        if (!$gitStatus['remote_connected']) {
            throw new DomainException('Git remote "origin" is not configured. Add your GitHub Repository URL in Step 1 above.');
        }

        $gitBin = $this->findGitBinary();
        if ($gitBin === null) {
            throw new DomainException('Git CLI is unavailable.');
        }

        // Ephemeral in-memory PAT auth for GitHub HTTPS (never saved in .git/config, DB, disk, or logs!).
        $extraEnv = ['GIT_TERMINAL_PROMPT' => '0'];
        $token = trim($oneTimeToken);
        if ($token !== '' && str_starts_with(strtolower((string) $gitStatus['remote_url']), 'https://github.com/')) {
            $authHeader = 'Authorization: Basic ' . base64_encode('x-access-token:' . $token);
            $extraEnv['GIT_CONFIG_COUNT'] = '1';
            $extraEnv['GIT_CONFIG_KEY_0'] = 'http.https://github.com/.extraheader';
            $extraEnv['GIT_CONFIG_VALUE_0'] = $authHeader;
        }

        $start = microtime(true);
        $backup = $this->createReleaseBackup('pre-git-push');
        $res = $this->runProcess([$gitBin, 'push', '-u', 'origin', $expectedBranch], 60, $extraEnv);
        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $ok = $res['exit'] === 0;
        $rawOutput = trim($res['stdout'] . ($res['stderr'] ? "\n" . $res['stderr'] : ''));
        if ($token !== '') {
            $rawOutput = str_replace($token, '[REDACTED]', $rawOutput);
        }
        $safeOutput = $this->scrubSecrets($rawOutput);

        $this->logDeployment([
            'method' => 'git_push',
            'branch' => $expectedBranch,
            'commit_sha' => $gitStatus['current_commit']['full'] ?? null,
            'status' => $ok ? 'success' : 'failed',
            'summary' => $ok ? 'Pushed committed branch "' . $expectedBranch . '" to origin (GitHub Actions triggered if configured).' : 'git push failed.',
            'backup_file' => $backup['file_name'],
            'error_message' => $ok ? null : $safeOutput,
            'executed_by' => $userId,
            'duration_ms' => $durationMs,
        ]);

        return [
            'success' => $ok,
            'output' => $safeOutput,
            'backup_file' => $backup['file_name'],
            'commit' => $gitStatus['current_commit'],
        ];
    }

    public function oneClickCommitAndPush(array $input, ?int $userId = null): array
    {
        $branch = trim((string) ($input['branch'] ?? 'main')) ?: 'main';
        $message = trim((string) ($input['commit_message'] ?? 'Website update')) ?: 'Website update';
        $token = (string) ($input['github_token'] ?? '');

        $commitResult = $this->gitCommitAll($message, $userId);
        $pushResult = $this->gitPushProduction($branch, $userId, $token);
        return [
            'success' => $pushResult['success'],
            'commit' => $commitResult,
            'push' => $pushResult,
        ];
    }

    private function validateRepoUrl(string $url): string
    {
        if (str_starts_with($url, '-') || preg_match('/[\x00-\x1f\x7f\s]/', $url) === 1) {
            throw new DomainException('GitHub Repository URL contains invalid characters.');
        }
        if (preg_match('#\Ahttps://[^/@\s]+/[^/\s]+/[^/\s]+?(?:\.git)?\z#i', $url) === 1) {
            return $url;
        }
        if (preg_match('#\Agit@github\.com:[^/\s]+/[^/\s]+?(?:\.git)?\z#i', $url) === 1) {
            return $url;
        }
        throw new DomainException('Use a clean HTTPS URL (without embedded tokens/passwords), e.g. https://github.com/username/repo.git (or SSH git@github.com:username/repo.git).');
    }

    private function isValidBranchName(string $branch): bool
    {
        return preg_match('/\A[a-zA-Z0-9._\/-]{1,64}\z/', $branch) === 1
            && !str_starts_with($branch, '-')
            && !str_contains($branch, '..');
    }

    private function isValidHttpUrl(string $url): bool
    {
        return preg_match('#\Ahttps?://[a-zA-Z0-9._:-]+(?:/[^\s]*)?\z#', $url) === 1;
    }

    public function deployViaFtp(array $options, ?int $userId = null): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Direct deployment from Admin Panel is restricted to local XAMPP.');
        }
        $confirmed = !empty($options['confirm']);
        $allowDelete = !empty($options['allow_delete']);
        if (!$confirmed) {
            throw new DomainException('Please review the preview and confirm deployment first.');
        }

        $cfg = $this->loadRawDeployConfig();
        $git = $this->getGitStatus();
        $changes = $this->getPendingChanges();
        if (!empty($changes['conflicts'])) {
            throw new DomainException('Unresolved Git merge conflicts detected. Resolve conflicts before deploying.');
        }
        if ($git['initialized'] && $git['branch'] !== $cfg['production_branch']) {
            throw new DomainException('Deployment blocked: current branch is "' . ($git['branch'] ?? 'unknown') . '", expected "' . $cfg['production_branch'] . '".');
        }
        if ($git['initialized'] && !$git['clean'] && empty($options['allow_uncommitted'])) {
            throw new DomainException('Commit all changes before deploying (or explicitly allow uncommitted preview upload).');
        }

        $toUpload = array_merge($changes['added'], $changes['modified']);
        $toDelete = $allowDelete ? $changes['deleted'] : [];
        if (!$toUpload && !$toDelete) {
            return [
                'success' => true,
                'summary' => 'No changed files pending deployment.',
                'uploaded' => 0,
                'deleted' => 0,
                'failed' => [],
            ];
        }

        $opened = $this->openFtpConnection($cfg);
        if (!$opened['ok']) {
            throw new DomainException($opened['error']);
        }

        $start = microtime(true);
        $backup = $this->createReleaseBackup('pre-ftp-deploy');
        $conn = $opened['conn'];
        $targetDir = $cfg['ftp_target_dir'];
        $uploaded = [];
        $deleted = [];
        $failed = [];
        $prevCommit = ($this->getLastDeployedRecord())['commit_sha'] ?? null;

        try {
            if (!@ftp_chdir($conn, $targetDir)) {
                throw new DomainException('Target remote directory "' . $targetDir . '" does not exist on FTP server.');
            }
            $ensuredDirs = [];
            foreach ($toUpload as $entry) {
                $rel = $entry['path'];
                if ($this->isExcludedPath($rel)) {
                    continue;
                }
                $localFull = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (!@is_file($localFull)) {
                    continue;
                }
                $remoteDir = trim(dirname($rel), '.\\/');
                if ($remoteDir !== '' && !isset($ensuredDirs[$remoteDir])) {
                    $this->ftpEnsureDirectory($conn, $targetDir . $remoteDir);
                    $ensuredDirs[$remoteDir] = true;
                }
                $remoteFull = $targetDir . $rel;
                if (@ftp_put($conn, $remoteFull, $localFull, FTP_BINARY)) {
                    $uploaded[] = $rel;
                } else {
                    $failed[] = 'Upload failed: ' . $rel;
                }
            }

            if ($allowDelete) {
                foreach ($toDelete as $entry) {
                    $rel = $entry['path'];
                    if ($this->isExcludedPath($rel) || in_array(strtolower($rel), self::PROTECTED_REMOTE_PATHS, true)) {
                        continue;
                    }
                    if (@ftp_delete($conn, $targetDir . $rel)) {
                        $deleted[] = $rel;
                    } else {
                        $failed[] = 'Delete skipped/failed: ' . $rel;
                    }
                }
            }
        } finally {
            @ftp_close($conn);
        }

        $status = $failed ? ($uploaded ? 'partial' : 'failed') : 'success';
        $summary = count($uploaded) . ' file(s) uploaded, ' . count($deleted) . ' deleted, ' . count($failed) . ' failed.';
        $this->logDeployment([
            'method' => 'manual_ftp',
            'branch' => $git['branch'],
            'commit_sha' => $git['current_commit']['full'] ?? null,
            'previous_commit_sha' => $prevCommit,
            'status' => $status,
            'summary' => $summary,
            'files_added' => count($changes['added']),
            'files_modified' => count($changes['modified']),
            'files_deleted' => count($deleted),
            'files_uploaded' => count($uploaded),
            'backup_file' => $backup['file_name'],
            'details_json' => json_encode(['uploaded' => $uploaded, 'deleted' => $deleted, 'failed' => $failed], JSON_UNESCAPED_SLASHES),
            'error_message' => $failed ? implode(' | ', array_slice($failed, 0, 10)) : null,
            'executed_by' => $userId,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);

        return [
            'success' => $status === 'success',
            'status' => $status,
            'summary' => $summary,
            'uploaded' => count($uploaded),
            'deleted' => count($deleted),
            'failed' => $failed,
            'backup_file' => $backup['file_name'],
        ];
    }

    public function rollbackRelease(string $backupFile, bool $uploadToFtp, ?int $userId = null): array
    {
        if (!$this->isLocalHostAllowed()) {
            throw new DomainException('Release rollback is restricted to local XAMPP.');
        }
        $path = $this->resolveReleaseBackupPath($backupFile);
        if ($path === null) {
            throw new DomainException('Selected release backup archive was not found.');
        }

        $stageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'freemilaan_rollback_' . bin2hex(random_bytes(5));
        if (!mkdir($stageDir, 0700, true)) {
            throw new DomainException('Could not create rollback staging directory.');
        }

        $start = microtime(true);
        $restored = 0;
        $failed = [];
        try {
            $phar = new PharData($path);
            $phar->extractTo($stageDir, null, true);
            unset($phar);

            $files = [];
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stageDir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($stageDir) + 1));
                    if (!$this->isExcludedPath($rel)) {
                        $files[] = $rel;
                    }
                }
            }

            if ($uploadToFtp) {
                $cfg = $this->loadRawDeployConfig();
                $opened = $this->openFtpConnection($cfg);
                if (!$opened['ok']) {
                    throw new DomainException($opened['error']);
                }
                $conn = $opened['conn'];
                try {
                    if (!@ftp_chdir($conn, $cfg['ftp_target_dir'])) {
                        throw new DomainException('Target remote directory not found.');
                    }
                    $ensured = [];
                    foreach ($files as $rel) {
                        $remoteDir = trim(dirname($rel), '.\\/');
                        if ($remoteDir !== '' && !isset($ensured[$remoteDir])) {
                            $this->ftpEnsureDirectory($conn, $cfg['ftp_target_dir'] . $remoteDir);
                            $ensured[$remoteDir] = true;
                        }
                        if (@ftp_put($conn, $cfg['ftp_target_dir'] . $rel, $stageDir . DIRECTORY_SEPARATOR . $rel, FTP_BINARY)) {
                            $restored++;
                        } else {
                            $failed[] = $rel;
                        }
                    }
                } finally {
                    @ftp_close($conn);
                }
            } else {
                foreach ($files as $rel) {
                    $dest = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $parent = dirname($dest);
                    if (!@is_dir($parent)) {
                        @mkdir($parent, 0755, true);
                    }
                    if (@copy($stageDir . DIRECTORY_SEPARATOR . $rel, $dest)) {
                        $restored++;
                    } else {
                        $failed[] = $rel;
                    }
                }
            }
        } finally {
            $this->removeDir($stageDir);
        }

        $status = $failed ? 'partial' : 'success';
        $target = $uploadToFtp ? 'live FTP server' : 'local project';
        $summary = "Rolled back $restored file(s) from $backupFile to $target" . ($failed ? ' (' . count($failed) . ' failed).' : '.');
        $this->logDeployment([
            'method' => 'rollback',
            'status' => $status,
            'summary' => $summary,
            'files_uploaded' => $restored,
            'backup_file' => $backupFile,
            'error_message' => $failed ? 'Failed: ' . implode(', ', array_slice($failed, 0, 10)) : null,
            'executed_by' => $userId,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);

        return ['success' => !$failed, 'summary' => $summary, 'restored' => $restored, 'failed' => $failed];
    }

    private function ftpEnsureDirectory($conn, string $remoteDir): void
    {
        $parts = array_filter(explode('/', str_replace('\\', '/', $remoteDir)));
        $path = '';
        foreach ($parts as $part) {
            $path .= '/' . $part;
            if (!@ftp_chdir($conn, $path)) {
                @ftp_mkdir($conn, $path);
            }
        }
    }

    private function removeDir(string $dir): void
    {
        if (!@is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $p = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($p) ? $this->removeDir($p) : @unlink($p);
        }
        @rmdir($dir);
    }

    public function runLocalDiagnostics(): array
    {
        if (!$this->isLocalHostAllowed()) {
            return [
                'allowed' => false,
                'checks' => [[
                    'name' => 'Environment Safety Guard',
                    'status' => 'WARNING',
                    'detail' => 'Local diagnostics are disabled on online hosting. Use Page 9 (Deployment Verification) instead.',
                ]],
            ];
        }

        $checks = [];
        $serverSoft = (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'CLI / Local PHP');
        $checks[] = [
            'name' => 'Apache / Web Server Status',
            'status' => stripos($serverSoft, 'apache') !== false ? 'PASS' : 'WARNING',
            'detail' => $serverSoft . (stripos($serverSoft, 'apache') === false ? ' (Apache not detected in current SAPI — fine for CLI/built-in tests)' : ''),
        ];
        $checks[] = [
            'name' => 'PHP Version',
            'status' => version_compare(PHP_VERSION, '8.0.0', '>=') ? 'PASS' : 'FAIL',
            'detail' => 'PHP ' . PHP_VERSION . ' (requires 8.0+)',
        ];

        $schemaMgr = new DatabaseSchemaManager($this->pdo);
        $dbConn = $schemaMgr->validateDatabaseConnection();
        $checks[] = [
            'name' => 'MySQL Connection',
            'status' => $dbConn['connected'] ? 'PASS' : 'FAIL',
            'detail' => $dbConn['connected'] ? ('Connected to ' . $dbConn['database'] . ' (' . $dbConn['mysql_version'] . ')') : ($dbConn['error'] ?? 'Failed'),
        ];

        $schema = $schemaMgr->detectDatabaseSchema(false);
        $checks[] = [
            'name' => 'Database Schema',
            'status' => $schema['up_to_date'] ? 'PASS' : 'WARNING',
            'detail' => $schema['up_to_date']
                ? ($schema['total_tables'] . ' tables, v' . $schema['schema_version'])
                : (count($schema['missing_tables']) . ' missing table(s), ' . $schema['missing_columns_count'] . ' missing column(s)'),
        ];

        $cfg = $this->getPublicDeployConfig();
        $checks[] = [
            'name' => 'Website URL',
            'status' => $cfg['local_site_url'] !== '' ? 'PASS' : 'WARNING',
            'detail' => $cfg['local_site_url'] !== '' ? $cfg['local_site_url'] : 'Not configured (APP_BASE_URL / local_site_url)',
        ];

        $errLogPath = (string) ini_get('error_log');
        $checks[] = [
            'name' => 'PHP Error Status',
            'status' => (ini_get('log_errors') ? 'PASS' : 'WARNING'),
            'detail' => 'display_errors=' . (ini_get('display_errors') ?: '0') . ', log_errors=' . (ini_get('log_errors') ?: '0') . ($errLogPath !== '' ? ' (' . basename($errLogPath) . ')' : ''),
        ];

        $required = ['index.php', 'photo.php', 'config/app.php', 'config/database.php', 'app/bootstrap.php', 'app/schema_manager.php', '.github/workflows/deploy.yml', '.htaccess'];
        $missingReq = array_values(array_filter($required, fn(string $f): bool => !@is_file($this->projectRoot . DIRECTORY_SEPARATOR . $f)));
        $checks[] = [
            'name' => 'Required File Availability',
            'status' => !$missingReq ? 'PASS' : 'FAIL',
            'detail' => !$missingReq ? 'All ' . count($required) . ' critical files present.' : ('Missing: ' . implode(', ', $missingReq)),
        ];

        $git = $this->getGitStatus();
        $checks[] = [
            'name' => 'Git Repository Status',
            'status' => $git['initialized'] ? 'PASS' : 'WARNING',
            'detail' => $git['initialized'] ? ('Initialized on branch "' . $git['branch'] . '" · ' . ($git['git_version'] ?? '')) : ($git['reason'] ?? 'Not initialized'),
        ];
        $checks[] = [
            'name' => 'Git Working Directory',
            'status' => !$git['initialized'] ? 'WARNING' : ($git['clean'] ? 'PASS' : 'WARNING'),
            'detail' => !$git['initialized'] ? 'Initialize Git first.' : ($git['clean'] ? 'Clean (all changes committed).' : ($git['raw_change_count'] . ' uncommitted file(s).')),
        ];

        $pending = $this->getPendingChanges();
        $checks[] = [
            'name' => 'Pending Changes',
            'status' => $pending['counts']['conflicts'] > 0 ? 'FAIL' : ($pending['counts']['pending'] > 0 ? 'WARNING' : 'PASS'),
            'detail' => $pending['counts']['added'] . ' new, ' . $pending['counts']['modified'] . ' modified, ' . $pending['counts']['deleted'] . ' deleted, ' . $pending['counts']['conflicts'] . ' conflict(s).',
        ];

        $localCfgExists = @is_file($this->projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'local.php');
        $checks[] = [
            'name' => 'Application Configuration',
            'status' => $localCfgExists ? 'PASS' : 'WARNING',
            'detail' => $localCfgExists ? 'config/local.php present (auto-ignored on live server).' : 'Using default local config.',
        ];

        $photoWritable = false;
        try {
            $dir = profile_photo_directory(true);
            $photoWritable = @is_dir($dir);
        } catch (Throwable) {
            $photoWritable = false;
        }
        $checks[] = [
            'name' => 'Upload Directory Permissions',
            'status' => $photoWritable ? 'PASS' : 'FAIL',
            'detail' => $photoWritable ? 'Private photo directory is writable.' : 'Photo storage directory is not writable.',
        ];

        return ['allowed' => true, 'checks' => $checks];
    }

    public function runDeploymentVerification(string $rawBaseUrl, ?int $userId = null): array
    {
        $baseUrl = rtrim(trim($rawBaseUrl), '/');
        if ($baseUrl === '' || !preg_match('#\Ahttps?://[a-zA-Z0-9._:-]+(?:/[^\s]*)?\z#', $baseUrl)) {
            throw new DomainException('Enter a valid http:// or https:// website URL to verify.');
        }

        $probe = function (string $url): array {
            if (extension_loaded('curl')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HEADER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_TIMEOUT => 12,
                    CURLOPT_CONNECTTIMEOUT => 6,
                    CURLOPT_USERAGENT => 'FreeMilaan-Deploy-Verifier/1.0',
                ]);
                $raw = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $err = curl_error($ch);
                $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
                curl_close($ch);
                $headers = is_string($raw) ? substr($raw, 0, $hdrSize) : '';
                $body = is_string($raw) ? substr($raw, $hdrSize) : '';
                return ['code' => $code, 'headers' => $headers, 'body' => $body, 'error' => $err];
            }
            return ['code' => 0, 'headers' => '', 'body' => '', 'error' => 'cURL extension disabled'];
        };

        $tests = [];
        $start = microtime(true);

        $home = $probe($baseUrl . '/?page=home');
        $tests[] = ['name' => 'Homepage Availability', 'status' => $home['code'] === 200 ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $home['code'] . ($home['error'] ? ' · ' . $home['error'] : '')];
        $tests[] = ['name' => 'PHP Execution & Rendering', 'status' => ($home['code'] === 200 && str_contains($home['body'], 'FreeMilaan') && !str_contains($home['body'], 'Fatal error')) ? 'PASS' : 'FAIL', 'detail' => str_contains($home['body'], 'Fatal error') ? 'PHP Fatal error detected in HTML!' : 'HTML rendered cleanly.'];
        $tests[] = ['name' => 'Session Cookie Handling', 'status' => stripos($home['headers'], 'Set-Cookie:') !== false && stripos($home['headers'], 'HttpOnly') !== false ? 'PASS' : 'WARNING', 'detail' => stripos($home['headers'], 'Set-Cookie:') !== false ? 'Session cookie emitted with security flags.' : 'No Set-Cookie header observed on homepage.'];
        $tests[] = ['name' => 'Database Connectivity (Indirect)', 'status' => $home['code'] === 503 ? 'FAIL' : ($home['code'] === 200 ? 'PASS' : 'WARNING'), 'detail' => $home['code'] === 503 ? 'HTTP 503 — check production DB credentials.' : 'No DB-unavailable 503 returned.'];

        $login = $probe($baseUrl . '/?page=login');
        $tests[] = ['name' => 'Login System & CSRF Form', 'status' => ($login['code'] === 200 && str_contains($login['body'], 'csrf_token')) ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $login['code']];

        $admin = $probe($baseUrl . '/?page=admin');
        $tests[] = ['name' => 'Admin Panel Auth Guard', 'status' => in_array($admin['code'], [302, 303, 403], true) ? 'PASS' : 'FAIL', 'detail' => 'Unauthenticated returned HTTP ' . $admin['code'] . ' (expected 302/403).'];

        $photo = $probe($baseUrl . '/photo.php?id=1');
        $tests[] = ['name' => 'File Upload / Photo Endpoint Guard', 'status' => in_array($photo['code'], [302, 403, 404], true) ? 'PASS' : 'WARNING', 'detail' => 'Unauthenticated photo.php returned HTTP ' . $photo['code']];

        $css = $probe($baseUrl . '/assets/css/style.css');
        $tests[] = ['name' => 'CSS Loading', 'status' => $css['code'] === 200 ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $css['code']];

        $js = $probe($baseUrl . '/assets/js/app.js');
        $tests[] = ['name' => 'JavaScript Loading', 'status' => $js['code'] === 200 ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $js['code']];

        $route404 = $probe($baseUrl . '/?page=does-not-exist-check');
        $tests[] = ['name' => 'URL Routing (404 Handling)', 'status' => $route404['code'] === 404 ? 'PASS' : 'WARNING', 'detail' => 'Unknown page returned HTTP ' . $route404['code']];

        $crit = $probe($baseUrl . '/?page=register');
        $tests[] = ['name' => 'Critical Pages (Register)', 'status' => $crit['code'] === 200 ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $crit['code']];

        $secDb = $probe($baseUrl . '/config/database.php');
        $tests[] = ['name' => 'Config File Protection (/config/database.php)', 'status' => in_array($secDb['code'], [403, 404], true) ? 'PASS' : 'FAIL', 'detail' => 'HTTP ' . $secDb['code'] . ' (must NOT be 200!)'];

        $hasFail = (bool) array_filter($tests, static fn(array $t): bool => $t['status'] === 'FAIL');
        $passCount = count(array_filter($tests, static fn(array $t): bool => $t['status'] === 'PASS'));
        $summary = "$passCount/" . count($tests) . ' checks passed against ' . $baseUrl;

        $this->logDeployment([
            'method' => 'verify',
            'status' => $hasFail ? 'partial' : 'success',
            'summary' => $summary,
            'details_json' => json_encode($tests, JSON_UNESCAPED_SLASHES),
            'executed_by' => $userId,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);

        return ['ok' => !$hasFail, 'url' => $baseUrl, 'summary' => $summary, 'tests' => $tests];
    }

    public function logDeployment(array $entry): int
    {
        try {
            $key = 'dep_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(4));
            $stmt = $this->pdo->prepare(
                'INSERT INTO deployment_logs
                    (deploy_key, method, branch, commit_sha, previous_commit_sha, status, summary,
                     files_added, files_modified, files_deleted, files_uploaded, backup_file,
                     details_json, error_message, executed_by, duration_ms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $key,
                $entry['method'] ?? 'manual_ftp',
                $entry['branch'] ?? null,
                $entry['commit_sha'] ?? null,
                $entry['previous_commit_sha'] ?? null,
                $entry['status'] ?? 'success',
                mb_substr((string) ($entry['summary'] ?? ''), 0, 500),
                (int) ($entry['files_added'] ?? 0),
                (int) ($entry['files_modified'] ?? 0),
                (int) ($entry['files_deleted'] ?? 0),
                (int) ($entry['files_uploaded'] ?? 0),
                $entry['backup_file'] ?? null,
                $entry['details_json'] ?? null,
                isset($entry['error_message']) && $entry['error_message'] !== null ? $this->scrubSecrets((string) $entry['error_message']) : null,
                $entry['executed_by'] ?? null,
                (int) ($entry['duration_ms'] ?? 0),
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (Throwable $exception) {
            error_log('FreeMilaan deployment log failed: ' . $exception->getMessage());
            return 0;
        }
    }

    public function getDeploymentHistory(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->prepare(
                "SELECT d.*, COALESCE(u.full_name, 'System') AS executed_by_name
                 FROM deployment_logs d
                 LEFT JOIN users u ON u.id = d.executed_by
                 ORDER BY d.id DESC LIMIT ?"
            );
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }
    }

    private function scrubSecrets(string $text): string
    {
        $cfg = $this->loadRawDeployConfig();
        if ($cfg['ftp_password'] !== '') {
            $text = str_replace($cfg['ftp_password'], '[REDACTED]', $text);
        }
        if (defined('DB_PASS') && DB_PASS !== '') {
            $text = str_replace((string) DB_PASS, '[REDACTED]', $text);
        }
        return mb_substr($text, 0, 1500);
    }
}
