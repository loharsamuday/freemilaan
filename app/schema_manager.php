<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/schema_definitions.php';

class DatabaseSchemaManager
{
    private const MAX_SCHEME_BYTES = 5 * 1024 * 1024;
    private const MAX_DATA_BUNDLE_BYTES = 25 * 1024 * 1024;
    private const MAX_PREVIEW_ROWS = 5;
    private const MAX_SAMPLE_ROWS = 500;
    private const MAX_IMPORT_ROWS_PER_TABLE = 10000;
    private const RESERVED_WORDS = [
        'add', 'all', 'alter', 'analyze', 'and', 'as', 'asc', 'between', 'by', 'call',
        'cascade', 'case', 'change', 'char', 'check', 'column', 'condition', 'constraint',
        'create', 'cross', 'current_date', 'current_time', 'current_timestamp', 'database',
        'default', 'delete', 'desc', 'describe', 'distinct', 'drop', 'else', 'exists',
        'explain', 'false', 'float', 'for', 'force', 'foreign', 'from', 'fulltext', 'grant',
        'group', 'having', 'in', 'index', 'inner', 'insert', 'int', 'integer', 'into', 'is',
        'join', 'key', 'keys', 'leading', 'left', 'like', 'limit', 'load', 'lock', 'long',
        'match', 'mod', 'natural', 'not', 'null', 'numeric', 'on', 'option', 'or', 'order',
        'outer', 'primary', 'procedure', 'range', 'read', 'references', 'regexp', 'rename',
        'replace', 'require', 'restrict', 'return', 'revoke', 'right', 'row', 'rows', 'schema',
        'select', 'set', 'show', 'sql', 'table', 'then', 'to', 'trigger', 'true', 'union',
        'unique', 'unlock', 'unsigned', 'update', 'usage', 'use', 'using', 'values', 'varchar',
        'when', 'where', 'while', 'with', 'write',
    ];

    private PDO $pdo;
    private string $dbName;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->dbName = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: (defined('DB_NAME') ? DB_NAME : ''));
    }

    public static function schemeMaxBytes(): int
    {
        return defined('DB_SCHEME_MAX_BYTES') ? max(1024, (int) DB_SCHEME_MAX_BYTES) : self::MAX_SCHEME_BYTES;
    }

    public static function backupDirectory(bool $requireWritable = false): string
    {
        $candidates = [];
        if (defined('DB_BACKUP_DIR') && is_string(DB_BACKUP_DIR) && trim(DB_BACKUP_DIR) !== '') {
            $candidates[] = rtrim(trim(DB_BACKUP_DIR), DIRECTORY_SEPARATOR);
        }
        $envDir = trim((string) (getenv('FREEMILAN_DB_BACKUP_DIR') ?: ''));
        if ($envDir !== '') {
            $candidates[] = rtrim($envDir, DIRECTORY_SEPARATOR);
        }
        $root = dirname(__DIR__);
        $candidates[] = dirname($root) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'db-backups';
        $candidates[] = dirname($root, 2) . DIRECTORY_SEPARATOR . 'freemilan-private' . DIRECTORY_SEPARATOR . 'db-backups';
        $candidates[] = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'db-backups';

        foreach ($candidates as $candidate) {
            if (@is_dir($candidate)) {
                if (!$requireWritable || self::isDirWritable($candidate)) {
                    self::ensureDirectoryProtected($candidate, $root);
                    return $candidate;
                }
            } elseif ($requireWritable && @mkdir($candidate, 0700, true)) {
                self::ensureDirectoryProtected($candidate, $root);
                return $candidate;
            }
        }

        $fallback = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'db-backups';
        if (!@is_dir($fallback) && $requireWritable) {
            @mkdir($fallback, 0700, true);
        }
        self::ensureDirectoryProtected($fallback, $root);
        return $fallback;
    }

    public static function previewDirectory(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'freemilaan_schema_previews';
        if (!@is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    private static function isDirWritable(string $directory): bool
    {
        $probe = $directory . DIRECTORY_SEPARATOR . '.probe-' . bin2hex(random_bytes(6));
        $handle = @fopen($probe, 'xb');
        if ($handle === false) {
            return false;
        }
        fclose($handle);
        @unlink($probe);
        return true;
    }

    private static function ensureDirectoryProtected(string $directory, string $projectRoot): void
    {
        $normDir = str_replace('\\', '/', rtrim($directory, '\\/'));
        $normRoot = str_replace('\\', '/', rtrim($projectRoot, '\\/'));
        if (str_starts_with(strtolower($normDir), strtolower($normRoot))) {
            $htaccess = $directory . DIRECTORY_SEPARATOR . '.htaccess';
            if (!@is_file($htaccess)) {
                @file_put_contents($htaccess, "Require all denied\n");
            }
        }
    }

    public static function tryCreateLocalDatabase(): array
    {
        if (!function_exists('db_is_local_environment') || !db_is_local_environment()) {
            return [
                'created' => false,
                'reason' => 'Automatic CREATE DATABASE is disabled on online/shared hosting. Create the database in your hosting control panel first.',
            ];
        }

        $config = db_config();
        $dbName = $config['name'];
        if (!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $dbName)) {
            return [
                'created' => false,
                'reason' => 'Configured database name contains unsupported characters.',
            ];
        }

        try {
            $serverPdo = db_connection_without_database();
            $charset = preg_match('/\A[a-zA-Z0-9_]+\z/', $config['charset']) ? $config['charset'] : 'utf8mb4';
            $serverPdo->exec('CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET ' . $charset . ' COLLATE ' . $charset . '_unicode_ci');
            return ['created' => true, 'database' => $dbName];
        } catch (Throwable $exception) {
            error_log('FreeMilaan local CREATE DATABASE failed: ' . $exception->getMessage());
            return [
                'created' => false,
                'reason' => 'Could not automatically create local database. Check MySQL user privileges.',
            ];
        }
    }

    public static function ensureInitialized(PDO $pdo): array
    {
        try {
            $versionStmt = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'schema_version' LIMIT 1");
            $currentVersion = $versionStmt ? $versionStmt->fetchColumn() : false;
            if ($currentVersion === APP_SCHEMA_VERSION) {
                return ['initialized' => true, 'ran_sync' => false, 'version' => APP_SCHEMA_VERSION];
            }
        } catch (PDOException) {
            // app_settings table missing or outdated — proceed to automatic initialization.
        }

        $manager = new self($pdo);
        $lockAcquired = false;
        try {
            $lockAcquired = (int) $pdo->query("SELECT GET_LOCK('freemilaan_auto_schema_init', 5)")->fetchColumn() === 1;
        } catch (Throwable) {
            $lockAcquired = false;
        }

        try {
            // Re-check inside lock.
            try {
                $versionStmt = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'schema_version' LIMIT 1");
                if ($versionStmt && $versionStmt->fetchColumn() === APP_SCHEMA_VERSION) {
                    return ['initialized' => true, 'ran_sync' => false, 'version' => APP_SCHEMA_VERSION];
                }
            } catch (PDOException) {
                // Continue syncing.
            }

            $syncResult = $manager->synchronizeDatabaseSchema(null, false, null, 'auto_init', 'Automatic bootstrap initialization');
            return [
                'initialized' => $syncResult['success'],
                'ran_sync' => true,
                'version' => APP_SCHEMA_VERSION,
                'tables_created' => $syncResult['tables_created'],
                'columns_added' => $syncResult['columns_added'],
                'errors' => $syncResult['errors'],
            ];
        } catch (Throwable $exception) {
            error_log('FreeMilaan auto schema initialization failed: ' . $exception->getMessage());
            return ['initialized' => false, 'ran_sync' => true, 'errors' => ['Automatic schema initialization could not complete. Check database privileges.']];
        } finally {
            if ($lockAcquired) {
                try {
                    $pdo->query("SELECT RELEASE_LOCK('freemilaan_auto_schema_init')");
                } catch (Throwable) {
                    // Ignore lock release failure.
                }
            }
        }
    }

    public function validateDatabaseConnection(): array
    {
        $config = function_exists('db_config') ? db_config() : ['env' => 'unknown', 'host' => '', 'port' => 3306, 'name' => $this->dbName];
        try {
            $row = $this->pdo->query('SELECT DATABASE() AS db_name, VERSION() AS db_version, CURRENT_USER() AS db_user')->fetch();
            $this->dbName = (string) ($row['db_name'] ?? $this->dbName);
            return [
                'connected' => true,
                'environment' => $config['env'] ?? 'local',
                'host' => $config['host'] ?? '',
                'port' => (int) ($config['port'] ?? 3306),
                'database' => $this->dbName,
                'mysql_version' => (string) ($row['db_version'] ?? 'unknown'),
                'php_version' => PHP_VERSION,
                'permissions' => $this->detectPermissions(),
            ];
        } catch (Throwable $exception) {
            error_log('FreeMilaan validateDatabaseConnection failed: ' . $exception->getMessage());
            return [
                'connected' => false,
                'environment' => $config['env'] ?? 'unknown',
                'database' => $this->dbName,
                'error' => 'Unable to verify database connection.',
            ];
        }
    }

    private function detectPermissions(): array
    {
        $perms = [
            'select' => false,
            'insert' => false,
            'update' => false,
            'delete' => false,
            'create' => false,
            'alter' => false,
            'index' => false,
            'drop' => false,
            'create_database' => false,
            'raw_grants' => [],
        ];

        try {
            $grants = $this->pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($grants as $grant) {
                $upper = strtoupper((string) $grant);
                // Redact any literal host/password artifacts if ever present.
                $perms['raw_grants'][] = preg_replace('/IDENTIFIED BY\s+\S+/i', 'IDENTIFIED BY [REDACTED]', (string) $grant);
                if (str_contains($upper, 'ALL PRIVILEGES')) {
                    foreach (['select', 'insert', 'update', 'delete', 'create', 'alter', 'index', 'drop'] as $k) {
                        $perms[$k] = true;
                    }
                    if (str_contains($upper, 'ON *.*')) {
                        $perms['create_database'] = true;
                    }
                    continue;
                }
                if (str_contains($upper, 'SELECT')) {
                    $perms['select'] = true;
                }
                if (str_contains($upper, 'INSERT')) {
                    $perms['insert'] = true;
                }
                if (str_contains($upper, 'UPDATE')) {
                    $perms['update'] = true;
                }
                if (str_contains($upper, 'DELETE')) {
                    $perms['delete'] = true;
                }
                if (preg_match('/\bCREATE\b/', $upper) === 1) {
                    $perms['create'] = true;
                    if (str_contains($upper, 'ON *.*')) {
                        $perms['create_database'] = true;
                    }
                }
                if (str_contains($upper, 'ALTER')) {
                    $perms['alter'] = true;
                }
                if (str_contains($upper, 'INDEX')) {
                    $perms['index'] = true;
                }
                if (str_contains($upper, 'DROP')) {
                    $perms['drop'] = true;
                }
            }
        } catch (Throwable) {
            // Some shared hosts restrict SHOW GRANTS; probe read safely.
            try {
                $this->pdo->query('SELECT 1');
                $perms['select'] = true;
            } catch (Throwable) {
                // Keep false.
            }
        }

        return $perms;
    }

    public function detectDatabaseSchema(bool $includeDynamic = true): array
    {
        $expected = app_expected_schema();
        $actualTables = [];
        $totalColumns = 0;

        $tableStmt = $this->pdo->prepare(
            'SELECT TABLE_NAME, ENGINE, TABLE_ROWS, TABLE_COLLATION
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?
             ORDER BY TABLE_NAME'
        );
        $tableStmt->execute([$this->dbName, 'BASE TABLE']);
        foreach ($tableStmt->fetchAll() as $row) {
            $tName = (string) $row['TABLE_NAME'];
            $columns = $this->detectExistingColumns($tName);
            $indexes = $this->detectExistingIndexes($tName);
            $foreignKeys = $this->detectExistingForeignKeys($tName);
            $totalColumns += count($columns);
            $actualTables[$tName] = [
                'name' => $tName,
                'engine' => (string) ($row['ENGINE'] ?? 'InnoDB'),
                'estimated_rows' => (int) ($row['TABLE_ROWS'] ?? 0),
                'collation' => (string) ($row['TABLE_COLLATION'] ?? ''),
                'columns' => $columns,
                'indexes' => $indexes,
                'foreign_keys' => $foreignKeys,
                'is_core' => isset($expected[$tName]),
            ];
        }

        $missingTables = [];
        $missingColumns = [];
        $missingIndexes = [];
        $missingForeignKeys = [];

        foreach ($expected as $tableName => $spec) {
            if (!isset($actualTables[$tableName])) {
                $missingTables[] = $tableName;
                continue;
            }
            $existingCols = $actualTables[$tableName]['columns'];
            foreach ($spec['columns'] as $colName => $colDef) {
                if (!isset($existingCols[$colName])) {
                    $missingColumns[$tableName][$colName] = $colDef;
                }
            }
            $existingIdx = $actualTables[$tableName]['indexes'];
            foreach ($spec['indexes'] as $idxName => $idxDef) {
                if (!isset($existingIdx[$idxName])) {
                    $missingIndexes[$tableName][$idxName] = $idxDef;
                }
            }
            $existingFk = $actualTables[$tableName]['foreign_keys'];
            foreach ($spec['foreign_keys'] as $fkName => $fkDef) {
                if (!isset($existingFk[$fkName])) {
                    $missingForeignKeys[$tableName][$fkName] = $fkDef;
                }
            }
        }

        $dynamicSchemes = [];
        if ($includeDynamic && isset($actualTables['dynamic_schemes'])) {
            try {
                $dynamicSchemes = $this->pdo->query(
                    'SELECT id, scheme_name, table_name, source_file, source_format, columns_json, created_at, updated_at
                     FROM dynamic_schemes ORDER BY updated_at DESC, id DESC'
                )->fetchAll();
            } catch (Throwable) {
                $dynamicSchemes = [];
            }
        }

        $schemaVersion = 'uninitialized';
        if (isset($actualTables['app_settings'])) {
            try {
                $ver = $this->pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'schema_version' LIMIT 1")->fetchColumn();
                if (is_string($ver) && $ver !== '') {
                    $schemaVersion = $ver;
                }
            } catch (Throwable) {
                // Keep uninitialized.
            }
        } elseif (isset($actualTables['schema_migrations'])) {
            $schemaVersion = '0.9.x (legacy)';
        }

        $missingColumnsCount = 0;
        foreach ($missingColumns as $cols) {
            $missingColumnsCount += count($cols);
        }

        return [
            'database' => $this->dbName,
            'schema_version' => $schemaVersion,
            'expected_version' => APP_SCHEMA_VERSION,
            'up_to_date' => !$missingTables && !$missingColumns && $schemaVersion === APP_SCHEMA_VERSION,
            'total_tables' => count($actualTables),
            'total_columns' => $totalColumns,
            'tables' => $actualTables,
            'missing_tables' => $missingTables,
            'missing_columns' => $missingColumns,
            'missing_columns_count' => $missingColumnsCount,
            'missing_indexes' => $missingIndexes,
            'missing_foreign_keys' => $missingForeignKeys,
            'dynamic_schemes' => $dynamicSchemes,
        ];
    }

    public function detectExistingColumns(string $tableName): array
    {
        if (!self::isValidIdentifier($tableName)) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY, EXTRA
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY ORDINAL_POSITION'
        );
        $stmt->execute([$this->dbName, $tableName]);
        $columns = [];
        foreach ($stmt->fetchAll() as $row) {
            $columns[(string) $row['COLUMN_NAME']] = [
                'name' => (string) $row['COLUMN_NAME'],
                'type' => (string) $row['COLUMN_TYPE'],
                'nullable' => $row['IS_NULLABLE'] === 'YES',
                'default' => $row['COLUMN_DEFAULT'],
                'key' => (string) $row['COLUMN_KEY'],
                'extra' => (string) $row['EXTRA'],
            ];
        }
        return $columns;
    }

    private function detectExistingIndexes(string $tableName): array
    {
        if (!self::isValidIdentifier($tableName)) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT INDEX_NAME
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
        );
        $stmt->execute([$this->dbName, $tableName]);
        $indexes = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $idx) {
            $indexes[(string) $idx] = true;
        }
        return $indexes;
    }

    private function detectExistingForeignKeys(string $tableName): array
    {
        if (!self::isValidIdentifier($tableName)) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT CONSTRAINT_NAME
             FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_TYPE = ?'
        );
        $stmt->execute([$this->dbName, $tableName, 'FOREIGN KEY']);
        $fks = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $fk) {
            $fks[(string) $fk] = true;
        }
        return $fks;
    }

    public function generateMigrationSQL(array $expectedSchema): array
    {
        $detected = $this->detectDatabaseSchema(false);
        $actualTables = $detected['tables'];
        $statements = [];
        $rollbackStatements = [];
        $tablesToCreate = [];
        $columnsToAdd = [];

        foreach ($expectedSchema as $tableName => $spec) {
            if (!self::isValidIdentifier($tableName)) {
                continue;
            }
            if (!isset($actualTables[$tableName])) {
                $parts = [];
                foreach ($spec['columns'] as $colName => $colDef) {
                    if (self::isValidIdentifier($colName)) {
                        $parts[] = '`' . $colName . '` ' . $colDef;
                    }
                }
                if (!empty($spec['primary'])) {
                    $parts[] = $spec['primary'];
                }
                foreach ($spec['indexes'] ?? [] as $idxDef) {
                    $parts[] = $idxDef;
                }
                foreach ($spec['foreign_keys'] ?? [] as $fkDef) {
                    $parts[] = $fkDef;
                }
                $sql = 'CREATE TABLE IF NOT EXISTS `' . $tableName . "` (\n    " . implode(",\n    ", $parts) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
                $statements[] = ['type' => 'create_table', 'table' => $tableName, 'column' => null, 'sql' => $sql];
                $rollbackStatements[] = ['type' => 'drop_table_if_empty', 'table' => $tableName, 'column' => null, 'sql' => 'DROP TABLE IF EXISTS `' . $tableName . '`'];
                $tablesToCreate[] = $tableName;
                continue;
            }

            $existingCols = $actualTables[$tableName]['columns'];
            foreach ($spec['columns'] as $colName => $colDef) {
                if (!self::isValidIdentifier($colName) || isset($existingCols[$colName])) {
                    continue;
                }
                $safeDef = $this->ensureSafeAddedColumnDefinition($colDef);
                $sql = 'ALTER TABLE `' . $tableName . '` ADD COLUMN `' . $colName . '` ' . $safeDef;
                $statements[] = ['type' => 'add_column', 'table' => $tableName, 'column' => $colName, 'sql' => $sql];
                $rollbackStatements[] = ['type' => 'drop_column_if_empty', 'table' => $tableName, 'column' => $colName, 'sql' => 'ALTER TABLE `' . $tableName . '` DROP COLUMN `' . $colName . '`'];
                $columnsToAdd[$tableName][] = $colName;
            }

            $existingIdx = $actualTables[$tableName]['indexes'];
            foreach ($spec['indexes'] ?? [] as $idxName => $idxDef) {
                if (!self::isValidIdentifier($idxName) || isset($existingIdx[$idxName])) {
                    continue;
                }
                $sql = 'ALTER TABLE `' . $tableName . '` ADD ' . $idxDef;
                $statements[] = ['type' => 'add_index', 'table' => $tableName, 'column' => $idxName, 'sql' => $sql];
                $rollbackStatements[] = ['type' => 'drop_index', 'table' => $tableName, 'column' => $idxName, 'sql' => 'ALTER TABLE `' . $tableName . '` DROP INDEX `' . $idxName . '`'];
            }

            $existingFk = $actualTables[$tableName]['foreign_keys'];
            foreach ($spec['foreign_keys'] ?? [] as $fkName => $fkDef) {
                if (!self::isValidIdentifier($fkName) || isset($existingFk[$fkName])) {
                    continue;
                }
                $sql = 'ALTER TABLE `' . $tableName . '` ADD ' . $fkDef;
                $statements[] = ['type' => 'add_fk', 'table' => $tableName, 'column' => $fkName, 'sql' => $sql];
                $rollbackStatements[] = ['type' => 'drop_fk', 'table' => $tableName, 'column' => $fkName, 'sql' => 'ALTER TABLE `' . $tableName . '` DROP FOREIGN KEY `' . $fkName . '`'];
            }
        }

        return [
            'statements' => $statements,
            'rollback_statements' => $rollbackStatements,
            'tables_to_create' => $tablesToCreate,
            'columns_to_add' => $columnsToAdd,
        ];
    }

    private function ensureSafeAddedColumnDefinition(string $colDef): string
    {
        // When adding a NOT NULL column to a potentially populated table without a default, avoid strict-mode failure.
        if (stripos($colDef, 'NOT NULL') !== false && stripos($colDef, 'DEFAULT') === false && stripos($colDef, 'AUTO_INCREMENT') === false) {
            return preg_replace('/\bNOT\s+NULL\b/i', 'NULL DEFAULT NULL', $colDef) ?? $colDef;
        }
        return $colDef;
    }

    public function createMissingTables(array $expectedSchema, bool $dryRun = false): array
    {
        $plan = $this->generateMigrationSQL($expectedSchema);
        $createStatements = array_values(array_filter(
            $plan['statements'],
            static fn(array $s): bool => $s['type'] === 'create_table'
        ));
        if ($dryRun || !$createStatements) {
            return ['dry_run' => $dryRun, 'statements' => $createStatements, 'created' => $plan['tables_to_create'], 'executed' => 0, 'errors' => []];
        }
        $exec = $this->executeSchemaMigration($createStatements, ['skip_log' => true]);
        return ['dry_run' => false, 'statements' => $createStatements, 'created' => $exec['tables_created_list'], 'executed' => $exec['executed_count'], 'errors' => $exec['errors']];
    }

    public function addMissingColumns(array $expectedSchema, bool $dryRun = false): array
    {
        $plan = $this->generateMigrationSQL($expectedSchema);
        $alterStatements = array_values(array_filter(
            $plan['statements'],
            static fn(array $s): bool => in_array($s['type'], ['add_column', 'add_index', 'add_fk'], true)
        ));
        if ($dryRun || !$alterStatements) {
            return ['dry_run' => $dryRun, 'statements' => $alterStatements, 'columns_to_add' => $plan['columns_to_add'], 'executed' => 0, 'errors' => []];
        }
        $exec = $this->executeSchemaMigration($alterStatements, ['skip_log' => true]);
        return ['dry_run' => false, 'statements' => $alterStatements, 'columns_added' => $exec['columns_added_list'], 'executed' => $exec['executed_count'], 'errors' => $exec['errors']];
    }

    public function executeSchemaMigration(array $statements, array $meta = []): array
    {
        $start = microtime(true);
        $results = [];
        $errors = [];
        $executedSql = [];
        $tablesCreated = [];
        $columnsAdded = [];
        $tablesAffected = [];

        foreach ($statements as $item) {
            $sql = is_array($item) ? (string) ($item['sql'] ?? '') : (string) $item;
            $type = is_array($item) ? (string) ($item['type'] ?? 'sql') : 'sql';
            $table = is_array($item) ? ($item['table'] ?? null) : null;
            $column = is_array($item) ? ($item['column'] ?? null) : null;
            if (trim($sql) === '') {
                continue;
            }
            $t0 = microtime(true);
            try {
                // Re-check idempotency for add_column / add_index / add_fk before executing.
                if ($type === 'add_column' && $table && $column) {
                    $existing = $this->detectExistingColumns((string) $table);
                    if (isset($existing[$column])) {
                        $results[] = ['status' => 'skipped', 'type' => $type, 'table' => $table, 'column' => $column, 'message' => 'Column already exists.', 'ms' => 0];
                        continue;
                    }
                } elseif ($type === 'add_index' && $table && $column) {
                    $existingIdx = $this->detectExistingIndexes((string) $table);
                    if (isset($existingIdx[$column])) {
                        $results[] = ['status' => 'skipped', 'type' => $type, 'table' => $table, 'column' => $column, 'message' => 'Index already exists.', 'ms' => 0];
                        continue;
                    }
                } elseif ($type === 'add_fk' && $table && $column) {
                    $existingFk = $this->detectExistingForeignKeys((string) $table);
                    if (isset($existingFk[$column])) {
                        $results[] = ['status' => 'skipped', 'type' => $type, 'table' => $table, 'column' => $column, 'message' => 'Foreign key already exists.', 'ms' => 0];
                        continue;
                    }
                }

                $this->pdo->exec($sql);
                $ms = (int) round((microtime(true) - $t0) * 1000);
                $executedSql[] = rtrim($sql, ';') . ';';
                if ($type === 'create_table' && $table) {
                    $tablesCreated[] = $table;
                } elseif ($type === 'add_column' && $table && $column) {
                    $columnsAdded[] = $table . '.' . $column;
                }
                if ($table) {
                    $tablesAffected[$table] = true;
                }
                $results[] = ['status' => 'applied', 'type' => $type, 'table' => $table, 'column' => $column, 'message' => 'Applied successfully.', 'ms' => $ms];
            } catch (PDOException $exception) {
                $ms = (int) round((microtime(true) - $t0) * 1000);
                $errMsg = $this->sanitizeErrorMessage($exception->getMessage());
                error_log('FreeMilaan schema statement failed: ' . $errMsg);
                $errors[] = $errMsg;
                $results[] = ['status' => 'failed', 'type' => $type, 'table' => $table, 'column' => $column, 'message' => $errMsg, 'ms' => $ms];
            }
        }

        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $migrationId = null;

        if (empty($meta['skip_log'])) {
            $migrationId = $this->logMigrationHistory([
                'source_type' => $meta['source_type'] ?? 'sync',
                'source_name' => $meta['source_name'] ?? 'Schema migration',
                'status' => $errors ? 'failed' : 'applied',
                'summary' => $meta['summary'] ?? (count($tablesCreated) . ' table(s) created, ' . count($columnsAdded) . ' column(s) added'),
                'executed_sql' => implode("\n\n", $executedSql),
                'rollback_sql' => isset($meta['rollback_statements']) ? json_encode($meta['rollback_statements'], JSON_UNESCAPED_SLASHES) : null,
                'tables_affected' => implode(', ', array_keys($tablesAffected)),
                'tables_created' => count($tablesCreated),
                'columns_added' => count($columnsAdded),
                'backup_file' => $meta['backup_file'] ?? null,
                'executed_by' => $meta['executed_by'] ?? null,
                'error_message' => $errors ? implode(' | ', $errors) : null,
                'duration_ms' => $durationMs,
            ]);
        }

        return [
            'success' => !$errors,
            'migration_id' => $migrationId,
            'executed_count' => count($executedSql),
            'tables_created' => count($tablesCreated),
            'tables_created_list' => $tablesCreated,
            'columns_added' => count($columnsAdded),
            'columns_added_list' => $columnsAdded,
            'tables_affected' => array_keys($tablesAffected),
            'duration_ms' => $durationMs,
            'results' => $results,
            'errors' => $errors,
        ];
    }

    public function synchronizeDatabaseSchema(
        ?array $expectedSchema = null,
        bool $dryRun = false,
        ?int $userId = null,
        string $sourceType = 'sync',
        string $sourceName = 'Application schema'
    ): array {
        $schema = $expectedSchema ?? app_expected_schema();
        $plan = $this->generateMigrationSQL($schema);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'success' => true,
                'tables_to_create' => $plan['tables_to_create'],
                'columns_to_add' => $plan['columns_to_add'],
                'statements' => $plan['statements'],
                'statement_count' => count($plan['statements']),
                'up_to_date' => !$plan['statements'],
            ];
        }

        $backupFile = null;
        $hasAlters = false;
        foreach ($plan['statements'] as $st) {
            if ($st['type'] !== 'create_table') {
                $hasAlters = true;
                break;
            }
        }
        if ($hasAlters) {
            try {
                $backup = $this->createDatabaseBackup('pre-sync');
                $backupFile = $backup['file_name'] ?? null;
            } catch (Throwable $exception) {
                error_log('FreeMilaan pre-sync backup skipped: ' . $exception->getMessage());
            }
        }

        $exec = $this->executeSchemaMigration($plan['statements'], [
            'skip_log' => true,
        ]);

        // Seed schema_migrations and default app_settings inside a DML transaction when tables exist.
        $this->seedCoreMetadata();

        $migrationId = null;
        if ($exec['executed_count'] > 0 || $exec['errors'] || $sourceType !== 'auto_init') {
            $summary = $exec['executed_count'] === 0 && !$exec['errors']
                ? 'Database schema is already up to date.'
                : ($exec['tables_created'] . ' table(s) created, ' . $exec['columns_added'] . ' column(s) added, ' . $exec['executed_count'] . ' statement(s) applied.');
            $rollbackMeta = array_values(array_filter(
                $plan['rollback_statements'],
                static function (array $r) use ($exec): bool {
                    if ($r['type'] === 'drop_table_if_empty') {
                        return in_array($r['table'], $exec['tables_created_list'], true);
                    }
                    if ($r['type'] === 'drop_column_if_empty') {
                        return in_array($r['table'] . '.' . $r['column'], $exec['columns_added_list'], true);
                    }
                    return false;
                }
            ));
            $executedSqlList = array_column($plan['statements'], 'sql');
            $migrationId = $this->logMigrationHistory([
                'source_type' => $sourceType,
                'source_name' => $sourceName,
                'status' => $exec['errors'] ? 'failed' : 'applied',
                'summary' => $summary,
                'executed_sql' => implode(";\n\n", $executedSqlList),
                'rollback_sql' => $rollbackMeta ? json_encode($rollbackMeta, JSON_UNESCAPED_SLASHES) : null,
                'tables_affected' => implode(', ', $exec['tables_affected']),
                'tables_created' => $exec['tables_created'],
                'columns_added' => $exec['columns_added'],
                'backup_file' => $backupFile,
                'executed_by' => $userId,
                'error_message' => $exec['errors'] ? implode(' | ', $exec['errors']) : null,
                'duration_ms' => $exec['duration_ms'],
            ]);
        }

        $exec['dry_run'] = false;
        $exec['migration_id'] = $migrationId;
        $exec['backup_file'] = $backupFile;
        $exec['schema_version'] = APP_SCHEMA_VERSION;
        return $exec;
    }

    private function seedCoreMetadata(): void
    {
        try {
            $this->pdo->beginTransaction();
            $migInsert = $this->pdo->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)');
            foreach (app_schema_migration_versions() as $version) {
                $migInsert->execute([$version]);
            }

            $settingInsert = $this->pdo->prepare(
                'INSERT INTO app_settings (setting_key, setting_value, value_type)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                     setting_value = IF(setting_key = ?, VALUES(setting_value), setting_value)'
            );
            foreach (app_default_settings() as $key => $meta) {
                $settingInsert->execute([$key, $meta['value'], $meta['type'], 'schema_version']);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('FreeMilaan metadata seeding failed: ' . $this->sanitizeErrorMessage($exception->getMessage()));
        }
    }

    public function logMigrationHistory(array $entry): int
    {
        try {
            $batch = (int) $this->pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM database_migrations')->fetchColumn();
            $key = 'mig_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(5));
            $stmt = $this->pdo->prepare(
                'INSERT INTO database_migrations
                    (migration_key, batch, source_type, source_name, status, summary, executed_sql, rollback_sql,
                     tables_affected, tables_created, columns_added, backup_file, executed_by, error_message, duration_ms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $key,
                $batch,
                $entry['source_type'] ?? 'sync',
                mb_substr((string) ($entry['source_name'] ?? ''), 0, 255),
                $entry['status'] ?? 'applied',
                mb_substr((string) ($entry['summary'] ?? ''), 0, 500),
                $entry['executed_sql'] ?? null,
                $entry['rollback_sql'] ?? null,
                isset($entry['tables_affected']) ? mb_substr((string) $entry['tables_affected'], 0, 2000) : null,
                (int) ($entry['tables_created'] ?? 0),
                (int) ($entry['columns_added'] ?? 0),
                $entry['backup_file'] ?? null,
                $entry['executed_by'] ?? null,
                $entry['error_message'] ?? null,
                (int) ($entry['duration_ms'] ?? 0),
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (Throwable $exception) {
            error_log('FreeMilaan logMigrationHistory failed: ' . $this->sanitizeErrorMessage($exception->getMessage()));
            return 0;
        }
    }

    public function getMigrationHistory(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        try {
            $stmt = $this->pdo->prepare(
                "SELECT m.id, m.migration_key, m.batch, m.source_type, m.source_name, m.status, m.summary,
                        m.tables_affected, m.tables_created, m.columns_added, m.backup_file, m.duration_ms,
                        m.error_message, m.executed_sql, (m.rollback_sql IS NOT NULL AND m.rollback_sql <> '' AND m.rollback_sql <> '[]') AS can_rollback,
                        m.created_at, COALESCE(u.full_name, 'System') AS executed_by_name
                 FROM database_migrations m
                 LEFT JOIN users u ON u.id = m.executed_by
                 ORDER BY m.id DESC
                 LIMIT ?"
            );
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }
    }

    public function rollbackMigration(int $migrationId, ?int $userId = null): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM database_migrations WHERE id = ?');
        $stmt->execute([$migrationId]);
        $record = $stmt->fetch();
        if (!$record) {
            throw new DomainException('Migration record not found.');
        }
        if ($record['status'] === 'rolled_back') {
            throw new DomainException('This migration has already been rolled back.');
        }
        $rawRollback = (string) ($record['rollback_sql'] ?? '');
        $steps = $rawRollback !== '' ? json_decode($rawRollback, true) : null;
        if (!is_array($steps) || !$steps) {
            throw new DomainException('This migration has no safe automatic rollback actions recorded.');
        }

        $backup = $this->createDatabaseBackup('pre-rollback');
        $executed = [];
        $skipped = [];
        $errors = [];
        $start = microtime(true);

        // Execute in reverse order (columns/indexes before tables).
        foreach (array_reverse($steps) as $step) {
            $type = (string) ($step['type'] ?? '');
            $table = (string) ($step['table'] ?? '');
            $col = (string) ($step['column'] ?? '');
            if (!self::isValidIdentifier($table)) {
                $skipped[] = "Skipped invalid table identifier '$table'.";
                continue;
            }
            $existingTables = $this->detectDatabaseSchema(false)['tables'];
            if (!isset($existingTables[$table])) {
                $skipped[] = "Table `$table` does not exist anymore.";
                continue;
            }

            try {
                if ($type === 'drop_table_if_empty') {
                    $rowCount = (int) $this->pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
                    if ($rowCount > 0) {
                        $skipped[] = "Skipped dropping `$table` because it contains $rowCount row(s). Data preserved.";
                        continue;
                    }
                    $sql = 'DROP TABLE IF EXISTS `' . $table . '`';
                    $this->pdo->exec($sql);
                    $this->pdo->prepare('DELETE FROM dynamic_schemes WHERE table_name = ?')->execute([$table]);
                    $executed[] = $sql . ';';
                } elseif ($type === 'drop_column_if_empty') {
                    if (!self::isValidIdentifier($col)) {
                        continue;
                    }
                    $existingCols = $this->detectExistingColumns($table);
                    if (!isset($existingCols[$col])) {
                        $skipped[] = "Column `$table`.`$col` does not exist anymore.";
                        continue;
                    }
                    $nonEmpty = (int) $this->pdo->query('SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $col . '` IS NOT NULL')->fetchColumn();
                    if ($nonEmpty > 0) {
                        $skipped[] = "Skipped dropping `$table`.`$col` because $nonEmpty row(s) contain data. Data preserved.";
                        continue;
                    }
                    $sql = 'ALTER TABLE `' . $table . '` DROP COLUMN `' . $col . '`';
                    $this->pdo->exec($sql);
                    $executed[] = $sql . ';';
                } else {
                    $skipped[] = "Skipped unsupported rollback step '$type'.";
                }
            } catch (Throwable $exception) {
                $errors[] = $this->sanitizeErrorMessage($exception->getMessage());
            }
        }

        if ($executed && !$errors) {
            $this->pdo->prepare("UPDATE database_migrations SET status = 'rolled_back' WHERE id = ?")->execute([$migrationId]);
        }

        $summary = count($executed) . ' rollback action(s) applied, ' . count($skipped) . ' skipped to protect data.';
        $this->logMigrationHistory([
            'source_type' => 'rollback',
            'source_name' => 'Rollback of migration #' . $migrationId,
            'status' => $errors ? 'failed' : 'applied',
            'summary' => $summary,
            'executed_sql' => implode("\n", $executed),
            'tables_affected' => (string) ($record['tables_affected'] ?? ''),
            'backup_file' => $backup['file_name'] ?? null,
            'executed_by' => $userId,
            'error_message' => $errors ? implode(' | ', $errors) : null,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);

        return [
            'success' => !$errors,
            'summary' => $summary,
            'executed' => $executed,
            'skipped' => $skipped,
            'errors' => $errors,
            'backup_file' => $backup['file_name'] ?? null,
        ];
    }

    public function createDatabaseBackup(string $label = 'manual'): array
    {
        $directory = self::backupDirectory(true);
        if (!self::isDirWritable($directory)) {
            throw new DomainException('Backup directory is not writable on this server.');
        }

        $fileName = 'freemilaan-backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql';
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new DomainException('Could not create backup file.');
        }

        $safeLabel = preg_replace('/[^a-zA-Z0-9_-]/', '', $label) ?: 'manual';
        fwrite($handle, "-- FreeMilaan Database Backup\n");
        fwrite($handle, '-- Label: ' . $safeLabel . "\n");
        fwrite($handle, '-- Created (UTC): ' . gmdate('Y-m-d H:i:s') . "\n");
        fwrite($handle, '-- Database: `' . $this->dbName . "`\n");
        fwrite($handle, "SET NAMES utf8mb4;\n");
        fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        $tables = $this->pdo->query(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ' . $this->pdo->quote($this->dbName) . " AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_COLUMN);

        $rowTotal = 0;
        try {
            foreach ($tables as $tableName) {
                $tName = (string) $tableName;
                if (!self::isValidIdentifier($tName)) {
                    continue;
                }
                $createRow = $this->pdo->query('SHOW CREATE TABLE `' . $tName . '`')->fetch();
                $createSql = (string) ($createRow['Create Table'] ?? '');
                fwrite($handle, "-- Table structure for `{$tName}`\n");
                $createIfNot = preg_replace('/^CREATE\s+TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $createSql);
                fwrite($handle, $createIfNot . ";\n\n");

                $rowsStmt = $this->pdo->query('SELECT * FROM `' . $tName . '`');
                while ($row = $rowsStmt->fetch(PDO::FETCH_ASSOC)) {
                    $cols = array_map(static fn(string $c): string => '`' . $c . '`', array_keys($row));
                    $vals = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $vals[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $vals[] = (string) $value;
                        } else {
                            $vals[] = $this->pdo->quote((string) $value);
                        }
                    }
                    fwrite($handle, 'INSERT IGNORE INTO `' . $tName . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
                    $rowTotal++;
                }
                fwrite($handle, "\n");
            }
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } catch (Throwable $exception) {
            fclose($handle);
            @unlink($path);
            error_log('FreeMilaan backup failed: ' . $this->sanitizeErrorMessage($exception->getMessage()));
            throw new DomainException('Database backup could not be completed.');
        }

        fclose($handle);
        return [
            'file_name' => $fileName,
            'size' => (int) (filesize($path) ?: 0),
            'tables' => count($tables),
            'rows' => $rowTotal,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];
    }

    public function listBackups(): array
    {
        $directory = self::backupDirectory(false);
        if (!@is_dir($directory)) {
            return [];
        }
        $files = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if (!preg_match('/\Afreemilaan-backup-\d{8}-\d{6}-[a-f0-9]{8}\.sql\z/', $entry)) {
                continue;
            }
            $full = $directory . DIRECTORY_SEPARATOR . $entry;
            if (!@is_file($full)) {
                continue;
            }
            $files[] = [
                'file_name' => $entry,
                'size' => (int) (filesize($full) ?: 0),
                'created_at' => gmdate('Y-m-d H:i:s', (int) (filemtime($full) ?: time())),
            ];
        }
        usort($files, static fn(array $a, array $b): int => strcmp($b['file_name'], $a['file_name']));
        return $files;
    }

    public function resolveBackupPath(string $fileName): ?string
    {
        if (!preg_match('/\Afreemilaan-backup-\d{8}-\d{6}-[a-f0-9]{8}\.sql\z/', $fileName)) {
            return null;
        }
        $directory = realpath(self::backupDirectory(false));
        if ($directory === false) {
            return null;
        }
        $full = realpath($directory . DIRECTORY_SEPARATOR . $fileName);
        if ($full === false || !@is_file($full)) {
            return null;
        }
        $dirMatches = DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp(dirname($full), $directory) === 0
            : strcmp(dirname($full), $directory) === 0;
        return $dirMatches ? $full : null;
    }

    public function restoreDatabaseBackup(string $fileName, bool $confirmed, ?int $userId = null): array
    {
        if (!$confirmed) {
            throw new DomainException('Please confirm backup restoration before proceeding.');
        }
        $path = $this->resolveBackupPath($fileName);
        if ($path === null) {
            throw new DomainException('Selected backup file was not found.');
        }
        $sqlContent = (string) file_get_contents($path);
        $statements = $this->splitSqlStatements($sqlContent);
        if (!$statements) {
            throw new DomainException('The backup file contains no valid SQL statements.');
        }

        // Strict allowlist for safe non-destructive restore.
        $allowed = [];
        foreach ($statements as $stmt) {
            $trimmed = trim($stmt);
            $upper = strtoupper($trimmed);
            if ($trimmed === '') {
                continue;
            }
            if (str_starts_with($upper, 'SET NAMES ')
                || str_starts_with($upper, 'SET FOREIGN_KEY_CHECKS=')
                || str_starts_with($upper, 'CREATE TABLE IF NOT EXISTS ')
                || str_starts_with($upper, 'INSERT IGNORE INTO ')) {
                $allowed[] = $trimmed;
            } else {
                throw new DomainException('Backup contains disallowed statement and was rejected for safety.');
            }
        }

        $safetyBackup = $this->createDatabaseBackup('pre-restore');
        $start = microtime(true);
        $executed = 0;
        $errors = [];

        foreach ($allowed as $sql) {
            try {
                $this->pdo->exec($sql);
                $executed++;
            } catch (PDOException $exception) {
                $errors[] = $this->sanitizeErrorMessage($exception->getMessage());
            }
        }

        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $this->logMigrationHistory([
            'source_type' => 'restore',
            'source_name' => $fileName,
            'status' => $errors ? 'failed' : 'applied',
            'summary' => "Restored $executed statement(s) non-destructively (INSERT IGNORE).",
            'executed_sql' => '-- Restored from ' . $fileName . " ($executed statements)",
            'backup_file' => $safetyBackup['file_name'] ?? null,
            'executed_by' => $userId,
            'error_message' => $errors ? implode(' | ', $errors) : null,
            'duration_ms' => $durationMs,
        ]);

        return [
            'success' => !$errors,
            'executed' => $executed,
            'safety_backup' => $safetyBackup['file_name'] ?? null,
            'errors' => $errors,
        ];
    }

    public function detectUploadedFileSchema(string $filePath, string $originalName, int $declaredSize): array
    {
        if (!@is_file($filePath) || !@is_readable($filePath)) {
            throw new DomainException('Uploaded scheme file could not be read.');
        }
        $actualSize = filesize($filePath);
        if ($actualSize === false || $actualSize < 1 || $actualSize > self::schemeMaxBytes() || ($declaredSize > 0 && $declaredSize !== $actualSize)) {
            throw new DomainException('Scheme file must be non-empty and no larger than ' . (int) (self::schemeMaxBytes() / 1024 / 1024) . ' MB.');
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $baseName = pathinfo($originalName, PATHINFO_FILENAME);

        if (in_array($ext, ['csv', 'tsv', 'txt'], true)) {
            $tables = $this->parseCsvFile($filePath, $baseName, $ext === 'tsv' ? "\t" : null);
            return $this->buildTabularSchemePlan($tables, $originalName, 'csv');
        }
        if ($ext === 'xlsx') {
            $tables = $this->parseXlsxFile($filePath, $baseName);
            return $this->buildTabularSchemePlan($tables, $originalName, 'xlsx');
        }
        if ($ext === 'xml') {
            $tables = $this->parseSpreadsheetXmlFile($filePath, $baseName);
            return $this->buildTabularSchemePlan($tables, $originalName, 'xml');
        }
        if ($ext === 'sql') {
            return $this->parseRestrictedSqlFile($filePath, $originalName);
        }

        throw new DomainException('Unsupported file type. Upload CSV, TSV, Excel (.xlsx), SpreadsheetML (.xml), or restricted schema SQL (.sql).');
    }

    private function parseCsvFile(string $filePath, string $baseName, ?string $forcedDelimiter = null): array
    {
        $raw = (string) file_get_contents($filePath);
        // Strip UTF-8 BOM.
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        if (trim($raw) === '') {
            throw new DomainException('The uploaded CSV file is empty.');
        }

        $delimiter = $forcedDelimiter ?? $this->detectCsvDelimiter($raw);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $headers = fgetcsv($stream, 0, $delimiter, '"', '\\');
        if (!is_array($headers) || !$headers) {
            fclose($stream);
            throw new DomainException('Could not detect column headers in the CSV file.');
        }
        $headers = array_map(static fn($h): string => trim((string) $h), $headers);
        if (implode('', $headers) === '') {
            fclose($stream);
            throw new DomainException('The first row of the CSV file must contain column headers.');
        }

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            if (!is_array($row) || (count($row) === 1 && trim((string) ($row[0] ?? '')) === '')) {
                continue;
            }
            $rows[] = array_map(static fn($v): string => trim((string) $v), $row);
            if (count($rows) >= self::MAX_IMPORT_ROWS_PER_TABLE) {
                break;
            }
        }
        fclose($stream);

        return [[
            'name' => $baseName,
            'headers' => $headers,
            'rows' => $rows,
        ]];
    }

    private function detectCsvDelimiter(string $raw): string
    {
        $firstLine = strtok($raw, "\r\n") ?: '';
        $candidates = [',', ';', "\t", '|'];
        $best = ',';
        $bestCount = -1;
        foreach ($candidates as $delimiter) {
            $fields = str_getcsv($firstLine, $delimiter, '"', '\\');
            $count = count($fields);
            if ($count > $bestCount) {
                $bestCount = $count;
                $best = $delimiter;
            }
        }
        return $best;
    }

    private function parseXlsxFile(string $filePath, string $baseName): array
    {
        $entries = $this->readXlsxEntries($filePath);
        if (!$entries) {
            throw new DomainException('Could not read the Excel (.xlsx) archive. Ensure it is a valid .xlsx file (or export as CSV).');
        }

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $ssXml = $this->safeLoadXml($entries['xl/sharedStrings.xml']);
            if ($ssXml !== null) {
                foreach ($ssXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $parts = [];
                        foreach ($si->r as $run) {
                            $parts[] = (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = implode('', $parts);
                    }
                }
            }
        }

        $sheetMeta = [];
        if (isset($entries['xl/workbook.xml'], $entries['xl/_rels/workbook.xml.rels'])) {
            $wbXml = $this->safeLoadXml($entries['xl/workbook.xml']);
            $relsXml = $this->safeLoadXml($entries['xl/_rels/workbook.xml.rels']);
            $relMap = [];
            if ($relsXml !== null) {
                foreach ($relsXml->Relationship as $rel) {
                    $id = (string) $rel['Id'];
                    $target = ltrim(str_replace('\\', '/', (string) $rel['Target']), '/');
                    if (!str_starts_with($target, 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    $relMap[$id] = $target;
                }
            }
            if ($wbXml !== null && isset($wbXml->sheets->sheet)) {
                $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
                foreach ($wbXml->sheets->sheet as $sheet) {
                    $rId = (string) $sheet->attributes($rNs)->id;
                    $target = $relMap[$rId] ?? '';
                    if ($target !== '' && isset($entries[$target])) {
                        $sheetMeta[] = ['name' => (string) $sheet['name'], 'path' => $target];
                    }
                }
            }
        }

        if (!$sheetMeta) {
            foreach (array_keys($entries) as $entryPath) {
                if (preg_match('/\Axl\/worksheets\/sheet\d+\.xml\z/', $entryPath)) {
                    $sheetMeta[] = ['name' => $baseName . '_' . pathinfo($entryPath, PATHINFO_FILENAME), 'path' => $entryPath];
                }
            }
        }

        $tables = [];
        foreach ($sheetMeta as $sheet) {
            $xml = $this->safeLoadXml($entries[$sheet['path']]);
            if ($xml === null || !isset($xml->sheetData->row)) {
                continue;
            }
            $grid = [];
            $maxCol = 0;
            foreach ($xml->sheetData->row as $rowNode) {
                $rowVals = [];
                $fallbackCol = 0;
                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIdx = $ref !== '' ? $this->excelColumnRefToIndex($ref) : $fallbackCol;
                    $fallbackCol = $colIdx + 1;
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }
                    $type = (string) ($cell['t'] ?? '');
                    $rawVal = '';
                    if ($type === 's') {
                        $sIdx = (int) ($cell->v ?? -1);
                        $rawVal = $sharedStrings[$sIdx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $rawVal = (string) ($cell->is->t ?? '');
                    } elseif ($type === 'b') {
                        $rawVal = ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
                    } else {
                        $rawVal = (string) ($cell->v ?? '');
                    }
                    $rowVals[$colIdx] = trim($rawVal);
                }
                if ($rowVals) {
                    $dense = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $dense[$c] = $rowVals[$c] ?? '';
                    }
                    $grid[] = $dense;
                }
                if (count($grid) > self::MAX_IMPORT_ROWS_PER_TABLE) {
                    break;
                }
            }
            if (!$grid) {
                continue;
            }
            $headers = array_shift($grid);
            if (implode('', $headers) === '') {
                continue;
            }
            $tables[] = [
                'name' => count($sheetMeta) === 1 && strtolower($sheet['name']) === 'sheet1' ? $baseName : $sheet['name'],
                'headers' => $headers,
                'rows' => $grid,
            ];
        }

        if (!$tables) {
            throw new DomainException('No readable sheets with header rows were found in the Excel file.');
        }
        return $tables;
    }

    private function readXlsxEntries(string $filePath): array
    {
        $wanted = static fn(string $name): bool => in_array($name, ['xl/sharedStrings.xml', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels'], true)
            || preg_match('/\Axl\/worksheets\/sheet\d+\.xml\z/', $name) === 1;

        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                $entries = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    $norm = str_replace('\\', '/', $name);
                    if ($wanted($norm)) {
                        $content = $zip->getFromIndex($i);
                        if (is_string($content) && strlen($content) <= 20 * 1024 * 1024) {
                            $entries[$norm] = $content;
                        }
                    }
                }
                $zip->close();
                return $entries;
            }
        }

        // Pure-PHP ZIP central-directory fallback (works when ZipArchive extension is disabled, using zlib gzinflate).
        $data = @file_get_contents($filePath);
        if (!is_string($data) || strlen($data) < 22) {
            return [];
        }
        $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
        if ($eocdPos === false || $eocdPos + 22 > strlen($data)) {
            return [];
        }
        $eocd = unpack('vdisk/vcdDisk/vcdEntries/vtotalEntries/VcdSize/VcdOffset/vcommentLen', substr($data, $eocdPos + 4, 18));
        if (!$eocd) {
            return [];
        }
        $pos = (int) $eocd['cdOffset'];
        $entries = [];
        for ($i = 0; $i < (int) $eocd['totalEntries']; $i++) {
            if ($pos + 46 > strlen($data) || substr($data, $pos, 4) !== "\x50\x4b\x01\x02") {
                break;
            }
            $hdr = unpack('vverMade/vverNeed/vflag/vmethod/vtime/vdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset', substr($data, $pos + 4, 42));
            if (!$hdr) {
                break;
            }
            $name = str_replace('\\', '/', substr($data, $pos + 46, (int) $hdr['nameLen']));
            $pos += 46 + (int) $hdr['nameLen'] + (int) $hdr['extraLen'] + (int) $hdr['commentLen'];
            if (!$wanted($name)) {
                continue;
            }
            $uncompSize = (int) $hdr['uncompSize'];
            if ($uncompSize > 20 * 1024 * 1024) {
                continue;
            }
            $loc = (int) $hdr['localOffset'];
            if ($loc + 30 > strlen($data) || substr($data, $loc, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }
            $locHdr = unpack('vnameLen/vextraLen', substr($data, $loc + 26, 4));
            $dataOffset = $loc + 30 + (int) $locHdr['nameLen'] + (int) $locHdr['extraLen'];
            $compData = substr($data, $dataOffset, (int) $hdr['compSize']);
            $method = (int) $hdr['method'];
            if ($method === 0) {
                $entries[$name] = $compData;
            } elseif ($method === 8 && function_exists('gzinflate')) {
                $inflated = @gzinflate($compData, 20 * 1024 * 1024);
                if (is_string($inflated)) {
                    $entries[$name] = $inflated;
                }
            }
        }
        return $entries;
    }

    private function parseSpreadsheetXmlFile(string $filePath, string $baseName): array
    {
        $raw = (string) file_get_contents($filePath);
        $xml = $this->safeLoadXml($raw);
        if ($xml === null) {
            throw new DomainException('Could not safely parse the SpreadsheetML XML file.');
        }
        $ssNs = 'urn:schemas-microsoft-com:office:spreadsheet';
        $tables = [];
        foreach ($xml->children($ssNs)->Worksheet ?? [] as $worksheet) {
            $wsAttrs = $worksheet->attributes($ssNs);
            $name = (string) ($wsAttrs['Name'] ?? $baseName);
            $grid = [];
            foreach ($worksheet->children($ssNs)->Table->Row ?? [] as $row) {
                $rowVals = [];
                foreach ($row->children($ssNs)->Cell ?? [] as $cell) {
                    $rowVals[] = trim((string) ($cell->children($ssNs)->Data ?? ''));
                }
                if ($rowVals && implode('', $rowVals) !== '') {
                    $grid[] = $rowVals;
                }
            }
            if (!$grid) {
                continue;
            }
            $headers = array_shift($grid);
            $tables[] = ['name' => $name, 'headers' => $headers, 'rows' => $grid];
        }
        if (!$tables) {
            throw new DomainException('No worksheets found in the uploaded XML file.');
        }
        return $tables;
    }

    private function safeLoadXml(string $xmlContent): ?SimpleXMLElement
    {
        if (trim($xmlContent) === '' || preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xmlContent) === 1) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlContent, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            return $xml instanceof SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private function excelColumnRefToIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/i', '', strtoupper($ref)) ?: 'A';
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $index - 1);
    }

    private function buildTabularSchemePlan(array $rawTables, string $originalName, string $format): array
    {
        $existingSchema = $this->detectDatabaseSchema(false)['tables'];
        $plannedTables = [];
        $usedTableNames = [];

        foreach ($rawTables as $rawTable) {
            $tableName = self::sanitizeIdentifier((string) $rawTable['name'], 'scheme', $usedTableNames);
            $usedTableNames[] = $tableName;
            $tableExists = isset($existingSchema[$tableName]);
            $existingCols = $tableExists ? $existingSchema[$tableName]['columns'] : [];

            $headers = $rawTable['headers'];
            $rows = $rawTable['rows'];
            $sampleRows = array_slice($rows, 0, self::MAX_SAMPLE_ROWS);

            $usedCols = [];
            $columns = [];
            $hasIdCol = false;

            foreach ($headers as $colIndex => $rawHeader) {
                $colLabel = $rawHeader !== '' ? $rawHeader : 'column_' . ($colIndex + 1);
                $colName = self::sanitizeIdentifier($colLabel, 'col', $usedCols);
                $usedCols[] = $colName;

                $values = [];
                foreach ($sampleRows as $r) {
                    $values[] = (string) ($r[$colIndex] ?? '');
                }
                $inferred = self::inferColumnType($values, $colName);
                $isExisting = isset($existingCols[$colName]);

                if ($colName === 'id' && $inferred['category'] === 'int' && $this->valuesAreUniquePositiveInts($values)) {
                    $hasIdCol = true;
                    $inferred['definition'] = 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT';
                    $inferred['is_primary'] = true;
                }

                $columns[] = [
                    'source_header' => $colLabel,
                    'source_index' => $colIndex,
                    'name' => $colName,
                    'type' => $inferred['sql_type'],
                    'category' => $inferred['category'],
                    'nullable' => $inferred['nullable'],
                    'default' => $inferred['default'],
                    'definition' => $inferred['definition'],
                    'is_empty' => $inferred['is_empty'],
                    'suggest_index' => !$isExisting && $this->shouldSuggestIndex($colName, $inferred['category']),
                    'is_primary' => !empty($inferred['is_primary']),
                    'exists' => $isExisting,
                    'existing_type' => $isExisting ? $existingCols[$colName]['type'] : null,
                ];
            }

            $autoPk = !$hasIdCol && !$tableExists;
            $addTimestamps = !$tableExists && !in_array('created_at', $usedCols, true) && !in_array('updated_at', $usedCols, true);

            $sqlPreview = $this->buildTablePlanSql($tableName, $tableExists, $columns, $autoPk, $addTimestamps);
            $plannedTables[] = [
                'source_name' => (string) $rawTable['name'],
                'table_name' => $tableName,
                'exists' => $tableExists,
                'auto_pk' => $autoPk,
                'add_timestamps' => $addTimestamps,
                'columns' => $columns,
                'new_columns_count' => count(array_filter($columns, static fn(array $c): bool => !$c['exists'])),
                'row_count' => count($rows),
                'sample_rows' => array_slice($rows, 0, self::MAX_PREVIEW_ROWS),
                'all_rows' => $rows,
                'sql_preview' => $sqlPreview,
            ];
        }

        return [
            'mode' => 'tabular',
            'source_file' => $originalName,
            'source_format' => $format,
            'tables' => $plannedTables,
            'warnings' => [],
        ];
    }

    private function buildTablePlanSql(string $tableName, bool $tableExists, array $columns, bool $autoPk, bool $addTimestamps): array
    {
        $sqls = [];
        if (!$tableExists) {
            $defs = [];
            $primary = '';
            $indexes = [];
            if ($autoPk) {
                $defs[] = '`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT';
                $primary = 'PRIMARY KEY (`id`)';
            }
            foreach ($columns as $col) {
                $defs[] = '`' . $col['name'] . '` ' . $col['definition'];
                if (!empty($col['is_primary'])) {
                    $primary = 'PRIMARY KEY (`' . $col['name'] . '`)';
                } elseif (!empty($col['suggest_index'])) {
                    $idxName = self::sanitizeIdentifier('idx_' . $tableName . '_' . $col['name'], 'idx');
                    $indexes[] = 'KEY `' . $idxName . '` (`' . $col['name'] . '`)';
                }
            }
            if ($addTimestamps) {
                $defs[] = '`created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP';
                $defs[] = '`updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP';
            }
            if ($primary !== '') {
                $defs[] = $primary;
            }
            foreach ($indexes as $idx) {
                $defs[] = $idx;
            }
            $sqls[] = [
                'type' => 'create_table',
                'table' => $tableName,
                'column' => null,
                'sql' => 'CREATE TABLE IF NOT EXISTS `' . $tableName . "` (\n    " . implode(",\n    ", $defs) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            ];
        } else {
            foreach ($columns as $col) {
                if (!empty($col['exists'])) {
                    continue;
                }
                $safeDef = $this->ensureSafeAddedColumnDefinition($col['definition']);
                $sqls[] = [
                    'type' => 'add_column',
                    'table' => $tableName,
                    'column' => $col['name'],
                    'sql' => 'ALTER TABLE `' . $tableName . '` ADD COLUMN `' . $col['name'] . '` ' . $safeDef,
                ];
                if (!empty($col['suggest_index'])) {
                    $idxName = self::sanitizeIdentifier('idx_' . $tableName . '_' . $col['name'], 'idx');
                    $sqls[] = [
                        'type' => 'add_index',
                        'table' => $tableName,
                        'column' => $idxName,
                        'sql' => 'ALTER TABLE `' . $tableName . '` ADD INDEX `' . $idxName . '` (`' . $col['name'] . '`)',
                    ];
                }
            }
        }
        return $sqls;
    }

    private function parseRestrictedSqlFile(string $filePath, string $originalName): array
    {
        $raw = (string) file_get_contents($filePath);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $rawStatements = $this->splitSqlStatements($raw);
        if (!$rawStatements) {
            throw new DomainException('No SQL statements were found in the uploaded file.');
        }

        $allowed = [];
        $rejected = [];
        $tablesTouched = [];

        foreach ($rawStatements as $stmt) {
            $clean = trim($stmt);
            if ($clean === '') {
                continue;
            }
            $upper = strtoupper(preg_replace('/\s+/', ' ', $clean) ?? $clean);

            // Hard security blocklist for dangerous / non-schema SQL.
            // Ignore legitimate FK/timestamp clauses (ON DELETE CASCADE, ON UPDATE CURRENT_TIMESTAMP) on the check copy only.
            $safetyCopy = preg_replace(
                '/\bON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|RESTRICT|NO\s+ACTION|SET\s+NULL|SET\s+DEFAULT|CURRENT_TIMESTAMP(?:\(\d?\))?)/i',
                '',
                $clean
            ) ?? $clean;
            if (preg_match('/\b(DROP|TRUNCATE|DELETE|UPDATE|INSERT|GRANT|REVOKE|LOAD_FILE|INTO\s+OUTFILE|INTO\s+DUMPFILE|CREATE\s+USER|ALTER\s+USER|CREATE\s+DATABASE|DROP\s+DATABASE|USE|SHUTDOWN|CALL|PROCEDURE|FUNCTION|TRIGGER|EVENT|VIEW|PREPARE|EXECUTE|HANDLER|SET\s+GLOBAL)\b/i', $safetyCopy) === 1) {
                $rejected[] = mb_substr($clean, 0, 140);
                continue;
            }

            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $clean, $m) === 1) {
                $table = strtolower($m[1]);
                if (!self::isValidIdentifier($table)) {
                    $rejected[] = mb_substr($clean, 0, 140);
                    continue;
                }
                $rewritten = preg_replace('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS\b)/i', 'CREATE TABLE IF NOT EXISTS ', $clean);
                $allowed[] = ['type' => 'create_table', 'table' => $table, 'column' => null, 'sql' => $rewritten];
                $tablesTouched[$table] = true;
            } elseif (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\b/i', $clean, $m) === 1) {
                $table = strtolower($m[1]);
                if (!self::isValidIdentifier($table)) {
                    $rejected[] = mb_substr($clean, 0, 140);
                    continue;
                }
                $col = null;
                if (preg_match('/\bADD\s+(?:COLUMN\s+)?`?([a-zA-Z0-9_]+)`?/i', $clean, $cm) === 1 && !in_array(strtoupper($cm[1]), ['INDEX', 'KEY', 'UNIQUE', 'CONSTRAINT', 'FOREIGN', 'PRIMARY'], true)) {
                    $col = strtolower($cm[1]);
                }
                $allowed[] = ['type' => $col ? 'add_column' : 'add_index', 'table' => $table, 'column' => $col, 'sql' => $clean];
                $tablesTouched[$table] = true;
            } elseif (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+`?([a-zA-Z0-9_]+)`?\s+ON\s+`?([a-zA-Z0-9_]+)`?/i', $clean, $m) === 1) {
                $idx = strtolower($m[1]);
                $table = strtolower($m[2]);
                if (!self::isValidIdentifier($table) || !self::isValidIdentifier($idx)) {
                    $rejected[] = mb_substr($clean, 0, 140);
                    continue;
                }
                $allowed[] = ['type' => 'add_index', 'table' => $table, 'column' => $idx, 'sql' => $clean];
                $tablesTouched[$table] = true;
            } else {
                $rejected[] = mb_substr($clean, 0, 140);
            }
        }

        if (!$allowed) {
            throw new DomainException('No permitted schema-only statements found (only CREATE TABLE, ALTER TABLE ... ADD, and CREATE INDEX are allowed).');
        }

        return [
            'mode' => 'sql',
            'source_file' => $originalName,
            'source_format' => 'sql',
            'statements' => $allowed,
            'rejected' => $rejected,
            'tables_touched' => array_keys($tablesTouched),
            'warnings' => $rejected ? [count($rejected) . ' disallowed statement(s) were filtered out for safety.'] : [],
        ];
    }

    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }
            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick) {
                if (($ch === '-' && $next === '-') || $ch === '#') {
                    $inLineComment = true;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                $escaped = $i > 0 && $sql[$i - 1] === '\\' && ($i < 2 || $sql[$i - 2] !== '\\');
                if (!$escaped) {
                    $inSingle = !$inSingle;
                }
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $escaped = $i > 0 && $sql[$i - 1] === '\\';
                if (!$escaped) {
                    $inDouble = !$inDouble;
                }
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                if (trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
                continue;
            }

            $current .= $ch;
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }
        return $statements;
    }

    public function applyUploadedSchemePlan(array $plan, array $options, ?int $userId = null): array
    {
        if (($plan['mode'] ?? '') === 'sql') {
            $statements = $plan['statements'] ?? [];
            if (!$statements) {
                throw new DomainException('No valid schema SQL statements to execute.');
            }
            $backup = $this->createDatabaseBackup('pre-sql-import');
            $rollback = [];
            $existing = $this->detectDatabaseSchema(false)['tables'];
            foreach ($statements as $st) {
                if ($st['type'] === 'create_table' && !isset($existing[$st['table']])) {
                    $rollback[] = ['type' => 'drop_table_if_empty', 'table' => $st['table'], 'column' => null, 'sql' => 'DROP TABLE IF EXISTS `' . $st['table'] . '`'];
                } elseif ($st['type'] === 'add_column' && !empty($st['column'])) {
                    $rollback[] = ['type' => 'drop_column_if_empty', 'table' => $st['table'], 'column' => $st['column'], 'sql' => 'ALTER TABLE `' . $st['table'] . '` DROP COLUMN `' . $st['column'] . '`'];
                }
            }
            $exec = $this->executeSchemaMigration($statements, [
                'source_type' => 'sql_import',
                'source_name' => (string) ($plan['source_file'] ?? 'uploaded.sql'),
                'backup_file' => $backup['file_name'] ?? null,
                'executed_by' => $userId,
                'rollback_statements' => $rollback,
            ]);
            $exec['backup_file'] = $backup['file_name'] ?? null;
            $exec['rows_imported'] = 0;
            return $exec;
        }

        // Tabular scheme (CSV / TSV / Excel XLSX / XML).
        $importRows = !empty($options['import_rows']);
        $tableOverrides = is_array($options['table_overrides'] ?? null) ? $options['table_overrides'] : [];
        $allStatements = [];
        $rollbackSteps = [];
        $tablesToImport = [];
        $existingSchema = $this->detectDatabaseSchema(false)['tables'];

        foreach ($plan['tables'] ?? [] as $idx => $tablePlan) {
            $override = is_array($tableOverrides[$idx] ?? null) ? $tableOverrides[$idx] : [];
            $tableName = self::sanitizeIdentifier((string) ($override['table_name'] ?? $tablePlan['table_name']), 'scheme');
            $tableExists = isset($existingSchema[$tableName]);
            $existingCols = $tableExists ? $existingSchema[$tableName]['columns'] : [];

            $colOverrides = is_array($override['columns'] ?? null) ? $override['columns'] : [];
            $finalCols = [];
            $usedCols = [];
            foreach ($tablePlan['columns'] as $cIdx => $col) {
                $co = is_array($colOverrides[$cIdx] ?? null) ? $colOverrides[$cIdx] : [];
                $colName = self::sanitizeIdentifier((string) ($co['name'] ?? $col['name']), 'col', $usedCols);
                $usedCols[] = $colName;
                $sqlType = $this->sanitizeAllowedColumnType((string) ($co['type'] ?? $col['type']), $col['type']);
                $nullable = isset($co['nullable']) ? (bool) $co['nullable'] : (bool) $col['nullable'];
                $isPk = !empty($col['is_primary']) && !$tableExists;
                $def = $isPk
                    ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT'
                    : ($sqlType . ($nullable ? ' NULL DEFAULT NULL' : ' NOT NULL'));
                $finalCols[] = [
                    'source_header' => $col['source_header'],
                    'source_index' => $col['source_index'],
                    'name' => $colName,
                    'type' => $sqlType,
                    'category' => $col['category'],
                    'nullable' => $nullable,
                    'definition' => $def,
                    'suggest_index' => isset($co['index']) ? (bool) $co['index'] : !empty($col['suggest_index']),
                    'is_primary' => $isPk,
                    'exists' => isset($existingCols[$colName]),
                ];
            }

            $autoPk = !$tableExists && !array_filter($finalCols, static fn(array $c): bool => !empty($c['is_primary']));
            $addTimestamps = !$tableExists && !in_array('created_at', $usedCols, true) && !in_array('updated_at', $usedCols, true);
            $sqls = $this->buildTablePlanSql($tableName, $tableExists, $finalCols, $autoPk, $addTimestamps);
            foreach ($sqls as $st) {
                $allStatements[] = $st;
                if ($st['type'] === 'create_table') {
                    $rollbackSteps[] = ['type' => 'drop_table_if_empty', 'table' => $tableName, 'column' => null, 'sql' => 'DROP TABLE IF EXISTS `' . $tableName . '`'];
                } elseif ($st['type'] === 'add_column') {
                    $rollbackSteps[] = ['type' => 'drop_column_if_empty', 'table' => $tableName, 'column' => $st['column'], 'sql' => 'ALTER TABLE `' . $tableName . '` DROP COLUMN `' . $st['column'] . '`'];
                }
            }

            $tablesToImport[] = [
                'scheme_name' => (string) ($tablePlan['source_name'] ?? $tableName),
                'table_name' => $tableName,
                'columns' => $finalCols,
                'rows' => $tablePlan['all_rows'] ?? [],
            ];
        }

        $backup = null;
        if (array_filter($allStatements, static fn(array $s): bool => $s['type'] !== 'create_table')) {
            $backup = $this->createDatabaseBackup('pre-scheme-upload');
        }

        $exec = $this->executeSchemaMigration($allStatements, [
            'source_type' => 'scheme_upload',
            'source_name' => (string) ($plan['source_file'] ?? 'scheme'),
            'backup_file' => $backup['file_name'] ?? null,
            'executed_by' => $userId,
            'rollback_statements' => $rollbackSteps,
        ]);

        // Record dynamic scheme metadata and optionally import rows safely via prepared statements.
        $rowsImported = 0;
        if ($exec['success']) {
            foreach ($tablesToImport as $meta) {
                $this->recordDynamicScheme($meta['scheme_name'], $meta['table_name'], (string) ($plan['source_file'] ?? ''), (string) ($plan['source_format'] ?? 'csv'), $meta['columns'], $userId);
                if ($importRows && $meta['rows']) {
                    $rowsImported += $this->importTabularRows($meta['table_name'], $meta['columns'], $meta['rows']);
                }
            }
        }

        $exec['backup_file'] = $backup['file_name'] ?? null;
        $exec['rows_imported'] = $rowsImported;
        return $exec;
    }

    private function recordDynamicScheme(string $schemeName, string $tableName, string $sourceFile, string $sourceFormat, array $columns, ?int $userId): void
    {
        try {
            $summaryCols = array_map(static fn(array $c): array => [
                'name' => $c['name'],
                'type' => $c['type'],
                'nullable' => $c['nullable'],
                'source_header' => $c['source_header'],
            ], $columns);
            $stmt = $this->pdo->prepare(
                'INSERT INTO dynamic_schemes (scheme_name, table_name, source_file, source_format, columns_json, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                     scheme_name = VALUES(scheme_name),
                     source_file = VALUES(source_file),
                     source_format = VALUES(source_format),
                     columns_json = VALUES(columns_json),
                     updated_at = NOW()'
            );
            $stmt->execute([
                mb_substr($schemeName, 0, 120),
                $tableName,
                mb_substr($sourceFile, 0, 255),
                mb_substr($sourceFormat, 0, 20),
                json_encode($summaryCols, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $userId,
            ]);
        } catch (Throwable $exception) {
            error_log('FreeMilaan dynamic scheme record failed: ' . $this->sanitizeErrorMessage($exception->getMessage()));
        }
    }

    private function importTabularRows(string $tableName, array $columns, array $rows): int
    {
        if (!self::isValidIdentifier($tableName) || !$columns) {
            return 0;
        }
        $existingCols = $this->detectExistingColumns($tableName);
        $insertCols = array_values(array_filter($columns, static fn(array $c): bool => isset($existingCols[$c['name']])));
        if (!$insertCols) {
            return 0;
        }

        $colNames = array_map(static fn(array $c): string => '`' . $c['name'] . '`', $insertCols);
        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
        $sql = 'INSERT IGNORE INTO `' . $tableName . '` (' . implode(', ', $colNames) . ') VALUES (' . $placeholders . ')';
        $stmt = $this->pdo->prepare($sql);

        $imported = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $params = [];
                foreach ($insertCols as $col) {
                    $raw = trim((string) ($row[$col['source_index']] ?? ''));
                    if ($raw === '') {
                        $params[] = null;
                    } elseif ($col['category'] === 'boolean') {
                        $params[] = in_array(strtolower($raw), ['1', 'true', 'yes', 'y'], true) ? 1 : 0;
                    } elseif ($col['category'] === 'int') {
                        $params[] = (int) $raw;
                    } else {
                        $params[] = $raw;
                    }
                }
                $stmt->execute($params);
                if ($stmt->rowCount() > 0) {
                    $imported++;
                }
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('FreeMilaan CSV/XLSX row import failed: ' . $this->sanitizeErrorMessage($exception->getMessage()));
        }
        return $imported;
    }

    public function exportDataBundle(?array $selectedTables = null): array
    {
        $schema = $this->detectDatabaseSchema(false);
        $allTables = array_keys($schema['tables']);
        $targets = $selectedTables ? array_values(array_intersect($allTables, $selectedTables)) : $allTables;
        $bundleTables = [];
        $totalRows = 0;

        foreach ($targets as $tableName) {
            if (!self::isValidIdentifier($tableName) || $tableName === 'database_migrations') {
                continue;
            }
            $rows = $this->pdo->query('SELECT * FROM `' . $tableName . '`')->fetchAll(PDO::FETCH_ASSOC);
            $bundleTables[$tableName] = [
                'columns' => array_keys($schema['tables'][$tableName]['columns']),
                'rows' => $rows,
            ];
            $totalRows += count($rows);
        }

        return [
            'format' => 'freemilaan_data_bundle_v1',
            'schema_version' => APP_SCHEMA_VERSION,
            'exported_at' => gmdate('Y-m-d H:i:s'),
            'total_tables' => count($bundleTables),
            'total_rows' => $totalRows,
            'tables' => $bundleTables,
        ];
    }

    public function importDataBundle(string $filePath, ?int $userId = null): array
    {
        $size = filesize($filePath);
        if ($size === false || $size < 2 || $size > self::MAX_DATA_BUNDLE_BYTES) {
            throw new DomainException('Data transfer bundle is empty or exceeds the 25 MB limit.');
        }
        $decoded = json_decode((string) file_get_contents($filePath), true);
        if (!is_array($decoded) || ($decoded['format'] ?? '') !== 'freemilaan_data_bundle_v1' || !is_array($decoded['tables'] ?? null)) {
            throw new DomainException('Invalid data transfer bundle format.');
        }

        $backup = $this->createDatabaseBackup('pre-data-transfer');
        $start = microtime(true);
        $existingTables = $this->detectDatabaseSchema(false)['tables'];
        $imported = 0;
        $tablesAffected = [];
        $errors = [];

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $this->pdo->beginTransaction();
            foreach ($decoded['tables'] as $tableName => $tableData) {
                if (!is_string($tableName) || !self::isValidIdentifier($tableName) || !isset($existingTables[$tableName])) {
                    continue;
                }
                $rows = $tableData['rows'] ?? [];
                if (!is_array($rows) || !$rows) {
                    continue;
                }
                $validCols = $existingTables[$tableName]['columns'];
                $tableImported = 0;
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $filtered = [];
                    foreach ($row as $col => $val) {
                        if (is_string($col) && isset($validCols[$col])) {
                            $filtered[$col] = $val;
                        }
                    }
                    if (!$filtered) {
                        continue;
                    }
                    $colSql = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', array_keys($filtered)));
                    $phSql = implode(', ', array_fill(0, count($filtered), '?'));
                    $stmt = $this->pdo->prepare('INSERT IGNORE INTO `' . $tableName . '` (' . $colSql . ') VALUES (' . $phSql . ')');
                    $stmt->execute(array_values($filtered));
                    if ($stmt->rowCount() > 0) {
                        $imported++;
                        $tableImported++;
                    }
                }
                if ($tableImported > 0) {
                    $tablesAffected[] = $tableName;
                }
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $errors[] = $this->sanitizeErrorMessage($exception->getMessage());
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $this->logMigrationHistory([
            'source_type' => 'data_transfer',
            'source_name' => 'Data transfer bundle import',
            'status' => $errors ? 'failed' : 'applied',
            'summary' => "Imported $imported new record(s) across " . count($tablesAffected) . ' table(s) (existing records preserved).',
            'tables_affected' => implode(', ', $tablesAffected),
            'backup_file' => $backup['file_name'] ?? null,
            'executed_by' => $userId,
            'error_message' => $errors ? implode(' | ', $errors) : null,
            'duration_ms' => $durationMs,
        ]);

        return [
            'success' => !$errors,
            'rows_imported' => $imported,
            'tables_affected' => $tablesAffected,
            'backup_file' => $backup['file_name'] ?? null,
            'errors' => $errors,
        ];
    }

    public function getDiagnostics(): array
    {
        $conn = $this->validateDatabaseConnection();
        $schema = $this->detectDatabaseSchema(true);
        $backupDir = self::backupDirectory(false);
        $backupWritable = @is_dir($backupDir) ? self::isDirWritable($backupDir) : false;

        $limitations = [];
        if (!$conn['permissions']['create']) {
            $limitations[] = 'Database user may lack CREATE privilege (required to auto-create new tables).';
        }
        if (!$conn['permissions']['alter']) {
            $limitations[] = 'Database user may lack ALTER privilege (required to add missing columns).';
        }
        if (!$conn['permissions']['create_database'] && ($conn['environment'] ?? '') === 'production') {
            $limitations[] = 'Shared hosting typically blocks CREATE DATABASE; create the database once via your hosting control panel.';
        }
        if (!class_exists('ZipArchive')) {
            $limitations[] = 'PHP ZipArchive extension is disabled; built-in pure-PHP zlib reader will be used for Excel .xlsx files.';
        }
        if (!function_exists('gzinflate')) {
            $limitations[] = 'PHP zlib extension is disabled; upload CSV/TSV instead of .xlsx files.';
        }
        if (!$backupWritable) {
            $limitations[] = 'Backup directory is not yet writable.';
        }

        return [
            'connection' => $conn,
            'schema' => [
                'database' => $schema['database'],
                'schema_version' => $schema['schema_version'],
                'expected_version' => $schema['expected_version'],
                'up_to_date' => $schema['up_to_date'],
                'total_tables' => $schema['total_tables'],
                'total_columns' => $schema['total_columns'],
                'missing_tables' => $schema['missing_tables'],
                'missing_columns' => $schema['missing_columns'],
                'missing_columns_count' => $schema['missing_columns_count'],
                'missing_indexes_count' => array_sum(array_map('count', $schema['missing_indexes'])),
                'missing_foreign_keys_count' => array_sum(array_map('count', $schema['missing_foreign_keys'])),
                'dynamic_schemes_count' => count($schema['dynamic_schemes']),
            ],
            'environment' => [
                'php_version' => PHP_VERSION,
                'app_env' => defined('APP_ENV') ? APP_ENV : 'unknown',
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'memory_limit' => (string) ini_get('memory_limit'),
                'max_execution_time' => (string) ini_get('max_execution_time'),
                'extensions' => [
                    'pdo_mysql' => extension_loaded('pdo_mysql'),
                    'mbstring' => extension_loaded('mbstring'),
                    'fileinfo' => extension_loaded('fileinfo'),
                    'gd' => extension_loaded('gd'),
                    'avif' => function_exists('imageavif'),
                    'webp' => function_exists('imagewebp'),
                    'zip' => class_exists('ZipArchive'),
                    'zlib' => function_exists('gzinflate'),
                    'simplexml' => function_exists('simplexml_load_string'),
                ],
                'backup_dir_writable' => $backupWritable,
            ],
            'limitations' => $limitations,
        ];
    }

    public static function sanitizeIdentifier(string $raw, string $prefix = 'col', array $used = []): string
    {
        $clean = strtolower(trim($raw));
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? '';
        $clean = trim($clean, '_');
        if ($clean === '') {
            $clean = $prefix;
        }
        if (ctype_digit($clean[0])) {
            $clean = $prefix . '_' . $clean;
        }
        if (in_array($clean, self::RESERVED_WORDS, true)) {
            $clean .= '_' . ($prefix === 'scheme' ? 'tbl' : 'col');
        }
        $clean = substr($clean, 0, 58);
        $base = $clean;
        $counter = 2;
        while (in_array($clean, $used, true)) {
            $clean = substr($base, 0, 54) . '_' . $counter;
            $counter++;
        }
        return $clean;
    }

    public static function isValidIdentifier(string $name): bool
    {
        return preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/', $name) === 1;
    }

    public static function inferColumnType(array $values, string $colName): array
    {
        $nonEmpty = [];
        $hasEmpty = false;
        $maxLen = 0;

        foreach ($values as $raw) {
            $val = trim((string) $raw);
            if ($val === '') {
                $hasEmpty = true;
                continue;
            }
            $nonEmpty[] = $val;
            $len = mb_strlen($val, 'UTF-8');
            if ($len > $maxLen) {
                $maxLen = $len;
            }
        }

        if (!$nonEmpty) {
            return [
                'category' => 'varchar',
                'sql_type' => 'VARCHAR(255)',
                'nullable' => true,
                'default' => 'NULL',
                'definition' => 'VARCHAR(255) NULL DEFAULT NULL',
                'is_empty' => true,
            ];
        }

        $nullable = $hasEmpty || true; // Safe default for evolving schemas.
        $allBoolWords = true;
        $allZeroOne = true;
        $allInt = true;
        $allDecimal = true;
        $allDate = true;
        $allDateTime = true;
        $maxIntVal = 0;
        $minIntVal = 0;
        $maxIntDigits = 1;
        $maxFracDigits = 0;
        $hasNewline = false;

        foreach ($nonEmpty as $val) {
            $lower = strtolower($val);
            if (!in_array($lower, ['0', '1', 'true', 'false', 'yes', 'no', 'y', 'n'], true)) {
                $allBoolWords = false;
            }
            if (!in_array($val, ['0', '1'], true)) {
                $allZeroOne = false;
            }
            if (preg_match('/\A-?(?:0|[1-9]\d*)\z/', $val) === 1) {
                $iv = (int) $val;
                if ($iv > $maxIntVal) {
                    $maxIntVal = $iv;
                }
                if ($iv < $minIntVal) {
                    $minIntVal = $iv;
                }
            } else {
                $allInt = false;
            }
            if (preg_match('/\A-?(?:0|[1-9]\d*)\.(\d+)\z/', $val, $dm) === 1) {
                $intPart = ltrim(explode('.', ltrim($val, '-'))[0], '0');
                $maxIntDigits = max($maxIntDigits, max(1, strlen($intPart)));
                $maxFracDigits = max($maxFracDigits, strlen($dm[1]));
            } else {
                $allDecimal = false;
            }
            if ($allDate) {
                $d = DateTimeImmutable::createFromFormat('!Y-m-d', $val);
                if (!$d || $d->format('Y-m-d') !== $val) {
                    $allDate = false;
                }
            }
            if ($allDateTime) {
                $normalized = str_replace('T', ' ', $val);
                $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized)
                    ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $normalized);
                if (!$dt) {
                    $allDateTime = false;
                }
            }
            if (str_contains($val, "\n") || str_contains($val, "\r")) {
                $hasNewline = true;
            }
        }

        $boolNameHint = preg_match('/\A(?:is_|has_|can_|allow_|show_|enable_|active|verified|enabled|flag)/', $colName) === 1;
        if ($allBoolWords && (!$allZeroOne || $boolNameHint)) {
            return [
                'category' => 'boolean',
                'sql_type' => 'TINYINT(1)',
                'nullable' => true,
                'default' => '0',
                'definition' => 'TINYINT(1) NULL DEFAULT 0',
                'is_empty' => false,
            ];
        }
        if ($allInt) {
            $fitsInt = $minIntVal >= -2147483648 && $maxIntVal <= 2147483647 && strlen((string) max(abs($minIntVal), abs($maxIntVal))) <= 9;
            $type = $fitsInt ? 'INT' : 'BIGINT';
            return [
                'category' => 'int',
                'sql_type' => $type,
                'nullable' => $nullable,
                'default' => 'NULL',
                'definition' => $type . ' NULL DEFAULT NULL',
                'is_empty' => false,
            ];
        }
        if ($allDecimal && $maxFracDigits > 0) {
            $scale = min(6, $maxFracDigits);
            $precision = min(65, max(10, $maxIntDigits + $scale));
            $type = "DECIMAL($precision,$scale)";
            return [
                'category' => 'decimal',
                'sql_type' => $type,
                'nullable' => $nullable,
                'default' => 'NULL',
                'definition' => $type . ' NULL DEFAULT NULL',
                'is_empty' => false,
            ];
        }
        if ($allDate) {
            return [
                'category' => 'date',
                'sql_type' => 'DATE',
                'nullable' => $nullable,
                'default' => 'NULL',
                'definition' => 'DATE NULL DEFAULT NULL',
                'is_empty' => false,
            ];
        }
        if ($allDateTime) {
            return [
                'category' => 'datetime',
                'sql_type' => 'DATETIME',
                'nullable' => $nullable,
                'default' => 'NULL',
                'definition' => 'DATETIME NULL DEFAULT NULL',
                'is_empty' => false,
            ];
        }
        if ($maxLen > 65000) {
            return [
                'category' => 'text',
                'sql_type' => 'LONGTEXT',
                'nullable' => true,
                'default' => 'NULL',
                'definition' => 'LONGTEXT NULL',
                'is_empty' => false,
            ];
        }
        if ($maxLen > 255 || $hasNewline) {
            return [
                'category' => 'text',
                'sql_type' => 'TEXT',
                'nullable' => true,
                'default' => 'NULL',
                'definition' => 'TEXT NULL',
                'is_empty' => false,
            ];
        }

        $roundedLen = max(50, min(255, (int) ceil($maxLen / 50) * 50));
        if (str_contains($colName, 'email') || str_contains($colName, 'url')) {
            $roundedLen = 255;
        }
        $type = "VARCHAR($roundedLen)";
        return [
            'category' => 'varchar',
            'sql_type' => $type,
            'nullable' => $nullable,
            'default' => 'NULL',
            'definition' => $type . ' NULL DEFAULT NULL',
            'is_empty' => false,
        ];
    }

    private function valuesAreUniquePositiveInts(array $values): bool
    {
        $seen = [];
        foreach ($values as $v) {
            $trimmed = trim((string) $v);
            if ($trimmed === '' || preg_match('/\A[1-9]\d*\z/', $trimmed) !== 1) {
                return false;
            }
            if (isset($seen[$trimmed])) {
                return false;
            }
            $seen[$trimmed] = true;
        }
        return count($seen) > 0;
    }

    private function shouldSuggestIndex(string $colName, string $category): bool
    {
        if (in_array($category, ['text'], true)) {
            return false;
        }
        return preg_match('/(?:_id$|^email$|^mobile|^phone|^status$|^slug$|^code$|_date$|^created_at$)/', $colName) === 1;
    }

    private function sanitizeAllowedColumnType(string $rawType, string $fallback): string
    {
        $upper = strtoupper(trim($rawType));
        if (preg_match('/\A(?:VARCHAR\(\d{1,3}\)|CHAR\(\d{1,3}\)|TEXT|LONGTEXT|INT|BIGINT|SMALLINT|TINYINT\(1\)|DECIMAL\(\d{1,2},\s*\d{1,2}\)|DATE|DATETIME|TIMESTAMP)\z/', $upper) === 1) {
            return preg_replace('/\s+/', '', $upper) ?? $upper;
        }
        return $fallback;
    }

    private function sanitizeErrorMessage(string $message): string
    {
        if (defined('DB_PASS') && DB_PASS !== '') {
            $message = str_replace((string) DB_PASS, '[REDACTED]', $message);
        }
        return mb_substr($message, 0, 500);
    }
}
