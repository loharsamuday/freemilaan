<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

function db_normalize_host(string $rawHost): string
{
    $host = strtolower(trim($rawHost));
    if ($host === '') {
        return '';
    }
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        return $end !== false ? substr($host, 1, $end - 1) : $host;
    }
    if (substr_count($host, ':') === 1) {
        return substr($host, 0, (int) strpos($host, ':'));
    }
    return $host;
}

function db_environment(): string
{
    $override = strtolower(trim((string) (getenv('DB_ENV') ?: getenv('APP_ENV') ?: '')));
    if (in_array($override, ['production', 'prod', 'online'], true)) {
        return 'production';
    }
    if (in_array($override, ['local', 'development', 'dev'], true)) {
        return 'local';
    }

    if (PHP_SAPI === 'cli') {
        return 'local';
    }

    $loopbackIps = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    $localHosts = ['localhost', '127.0.0.1', '::1'];

    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $serverAddr = trim((string) ($_SERVER['SERVER_ADDR'] ?? ''));
    $serverName = db_normalize_host((string) ($_SERVER['SERVER_NAME'] ?? ''));
    $httpHost = db_normalize_host((string) ($_SERVER['HTTP_HOST'] ?? ''));

    $isLoopbackClient = in_array($remoteAddr, $loopbackIps, true);
    $isLoopbackServer = $serverAddr === '' || in_array($serverAddr, $loopbackIps, true);
    $isLocalHost = in_array($serverName, $localHosts, true)
        || in_array($httpHost, $localHosts, true)
        || str_ends_with($serverName, '.localhost')
        || str_ends_with($httpHost, '.localhost')
        || str_ends_with($serverName, '.test')
        || str_ends_with($httpHost, '.test');

    return ($isLoopbackClient && $isLoopbackServer && $isLocalHost) ? 'local' : 'production';
}

function db_is_local_environment(): bool
{
    return db_environment() === 'local';
}

function db_is_readable_file(string $path): bool
{
    return $path !== '' && @is_file($path) && @is_readable($path);
}

function db_production_config_candidates(): array
{
    $candidates = [];
    $envPath = trim((string) (getenv('FREEMILAN_PROD_CONFIG') ?: ''));
    if ($envPath !== '') {
        $candidates[] = $envPath;
    }

    // Outside public web root (e.g., InfinityFree sibling to htdocs, or XAMPP subfolder).
    $candidates[] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'production.php';
    $candidates[] = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'production.php';
    // Fallback inside protected config/ directory (denied via .htaccess and ignored by Git).
    $candidates[] = __DIR__ . DIRECTORY_SEPARATOR . 'production.php';

    return $candidates;
}

function db_bootstrap_config(): void
{
    static $bootstrapped = false;
    if ($bootstrapped) {
        return;
    }
    $bootstrapped = true;

    $isLocal = db_is_local_environment();
    if ($isLocal) {
        $localConfig = __DIR__ . DIRECTORY_SEPARATOR . 'local.php';
        if (db_is_readable_file($localConfig)) {
            require_once $localConfig;
        }
    } else {
        // Never load config/local.php in production, even if uploaded accidentally.
        foreach (db_production_config_candidates() as $candidate) {
            if (db_is_readable_file($candidate)) {
                require_once $candidate;
                break;
            }
        }
    }

    $envPort = getenv('DB_PORT');
    $envPass = getenv('DB_PASS');

    if ($isLocal) {
        $defaults = [
            'DB_HOST' => getenv('DB_HOST') ?: '127.0.0.1',
            'DB_PORT' => ($envPort !== false && $envPort !== '') ? (int) $envPort : 3306,
            'DB_NAME' => getenv('DB_NAME') ?: 'freemilan',
            'DB_USER' => getenv('DB_USER') ?: 'root',
            'DB_PASS' => $envPass !== false ? (string) $envPass : '',
            'DB_CHARSET' => getenv('DB_CHARSET') ?: 'utf8mb4',
        ];
    } else {
        $defaults = [
            'DB_HOST' => getenv('DB_HOST') ?: 'sql307.infinityfree.com',
            'DB_PORT' => ($envPort !== false && $envPort !== '') ? (int) $envPort : 3306,
            'DB_NAME' => getenv('DB_NAME') ?: 'if0_43782354_freemilaan',
            'DB_USER' => getenv('DB_USER') ?: 'if0_43782354',
            'DB_PASS' => $envPass !== false ? (string) $envPass : 'dBAOzMWvqco2',
            'DB_CHARSET' => getenv('DB_CHARSET') ?: 'utf8mb4',
        ];
    }

    foreach ($defaults as $constant => $value) {
        if (!defined($constant)) {
            define($constant, $value);
        }
    }
}

function db_config(): array
{
    db_bootstrap_config();

    $port = (int) DB_PORT;
    if ($port < 1 || $port > 65535) {
        $port = 3306;
    }

    return [
        'env' => db_environment(),
        'host' => trim((string) DB_HOST),
        'port' => $port,
        'name' => trim((string) DB_NAME),
        'user' => trim((string) DB_USER),
        'pass' => (string) DB_PASS,
        'charset' => trim((string) DB_CHARSET) ?: 'utf8mb4',
    ];
}

function db_connection(bool $fresh = false): PDO
{
    static $connection = null;
    if (!$fresh && $connection instanceof PDO) {
        return $connection;
    }

    $config = db_config();
    $isPlaceholderName = $config['name'] === '' || str_ends_with(strtoupper($config['name']), '_XXX');

    if ($config['host'] === '' || $config['user'] === '' || $isPlaceholderName) {
        error_log('FreeMilaan database configuration is incomplete [' . $config['env'] . ']. Verify DB_HOST, DB_NAME, DB_USER, and private production config.');
        throw new RuntimeException('Database configuration is incomplete.');
    }
    if ($config['env'] === 'production' && $config['pass'] === '') {
        error_log('FreeMilaan production database password is missing [production]. Configure private production.php or DB_PASS.');
        throw new RuntimeException('Database configuration is incomplete.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['name'],
        $config['charset']
    );

    try {
        $pdo = new PDO(
            $dsn,
            $config['user'],
            $config['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $exception) {
        $safeMessage = $exception->getMessage();
        if ($config['pass'] !== '') {
            $safeMessage = str_replace($config['pass'], '[REDACTED]', $safeMessage);
        }
        error_log('FreeMilaan database connection failed [' . $config['env'] . ']: ' . $safeMessage);
        throw new RuntimeException('Database connection failed.');
    }

    if (!$fresh) {
        $connection = $pdo;
    }
    return $pdo;
}

function db_connection_without_database(): PDO
{
    $config = db_config();
    if ($config['host'] === '' || $config['user'] === '') {
        throw new RuntimeException('Database server configuration is incomplete.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;charset=%s',
        $config['host'],
        $config['port'],
        $config['charset']
    );

    try {
        return new PDO(
            $dsn,
            $config['user'],
            $config['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $exception) {
        $safeMessage = $exception->getMessage();
        if ($config['pass'] !== '') {
            $safeMessage = str_replace($config['pass'], '[REDACTED]', $safeMessage);
        }
        error_log('FreeMilaan database server connection failed [' . $config['env'] . ']: ' . $safeMessage);
        throw new RuntimeException('Database server connection failed.');
    }
}

db_bootstrap_config();
