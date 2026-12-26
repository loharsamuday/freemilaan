<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/schema_manager.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');

$sendJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

$sessionUser = current_user();
$admin = $sessionUser ? refresh_user($pdo, (int) $sessionUser['id']) : null;
if (!$admin) {
    $sendJson(['ok' => false, 'error' => 'Authentication required.'], 401);
}
if ($admin['role'] !== 'admin') {
    $sendJson(['ok' => false, 'error' => 'Administrator permission required.'], 403);
}

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'status');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$readActions = ['status', 'history', 'diagnostics', 'backups', 'download_backup', 'export_data_bundle'];

if (!in_array($action, $readActions, true)) {
    if ($method !== 'POST') {
        $sendJson(['ok' => false, 'error' => 'POST method required.'], 405);
    }
    $submittedCsrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($submittedCsrf) || !hash_equals(csrf_token(), $submittedCsrf)) {
        $sendJson(['ok' => false, 'error' => 'Invalid or expired CSRF token. Refresh the page and retry.'], 419);
    }
}

$manager = new DatabaseSchemaManager($pdo);
$adminId = (int) $admin['id'];

$savePreviewToken = static function (array $plans, int $ownerId): string {
    $dir = DatabaseSchemaManager::previewDirectory();
    // Clean expired preview files (> 30 min).
    foreach (glob($dir . DIRECTORY_SEPARATOR . 'preview_*.json') ?: [] as $old) {
        if (@is_file($old) && (time() - (int) @filemtime($old)) > 1800) {
            @unlink($old);
        }
    }
    $token = bin2hex(random_bytes(24));
    $payload = [
        'owner_id' => $ownerId,
        'created_at' => time(),
        'plans' => $plans,
    ];
    file_put_contents($dir . DIRECTORY_SEPARATOR . 'preview_' . $token . '.json', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $token;
};

$loadPreviewToken = static function (string $token, int $ownerId): ?array {
    if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) {
        return null;
    }
    $file = DatabaseSchemaManager::previewDirectory() . DIRECTORY_SEPARATOR . 'preview_' . $token . '.json';
    if (!@is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || (int) ($data['owner_id'] ?? 0) !== $ownerId || (time() - (int) ($data['created_at'] ?? 0)) > 1800) {
        @unlink($file);
        return null;
    }
    return ['file' => $file, 'plans' => $data['plans'] ?? []];
};

$stripInternalRowsForPreview = static function (array $plan): array {
    if (($plan['mode'] ?? '') === 'tabular' && isset($plan['tables'])) {
        foreach ($plan['tables'] as &$t) {
            unset($t['all_rows']);
        }
        unset($t);
    }
    return $plan;
};

try {
    switch ($action) {
        case 'status':
        case 'diagnostics':
            $diag = $manager->getDiagnostics();
            $schema = $manager->detectDatabaseSchema(true);
            $tableList = [];
            foreach ($schema['tables'] as $t) {
                $tableList[] = [
                    'name' => $t['name'],
                    'engine' => $t['engine'],
                    'estimated_rows' => $t['estimated_rows'],
                    'column_count' => count($t['columns']),
                    'index_count' => count($t['indexes']),
                    'fk_count' => count($t['foreign_keys']),
                    'is_core' => $t['is_core'],
                ];
            }
            $sendJson([
                'ok' => true,
                'diagnostics' => $diag,
                'tables' => $tableList,
                'dynamic_schemes' => $schema['dynamic_schemes'],
                'backups' => $manager->listBackups(),
                'history' => $manager->getMigrationHistory(25),
            ]);

        case 'history':
            $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
            $sendJson(['ok' => true, 'history' => $manager->getMigrationHistory($limit)]);

        case 'backups':
            $sendJson(['ok' => true, 'backups' => $manager->listBackups()]);

        case 'preview_sync':
            $preview = $manager->synchronizeDatabaseSchema(null, true, $adminId);
            $sendJson(['ok' => true, 'preview' => $preview]);

        case 'execute_sync':
            $result = $manager->synchronizeDatabaseSchema(null, false, $adminId, 'sync', 'Admin manual schema sync');
            $sendJson(['ok' => $result['success'], 'result' => $result, 'diagnostics' => $manager->getDiagnostics()]);

        case 'upload_preview':
            $upload = $_FILES['scheme_files'] ?? null;
            if (!is_array($upload) || !isset($upload['name'], $upload['tmp_name'], $upload['size'], $upload['error'])) {
                throw new DomainException('Choose one or more scheme files (CSV, TSV, XLSX, XML, or SQL) to analyze.');
            }
            $names = is_array($upload['name']) ? $upload['name'] : [$upload['name']];
            $tmpNames = is_array($upload['tmp_name']) ? $upload['tmp_name'] : [$upload['tmp_name']];
            $sizes = is_array($upload['size']) ? $upload['size'] : [$upload['size']];
            $errors = is_array($upload['error']) ? $upload['error'] : [$upload['error']];

            $plans = [];
            $publicPlans = [];
            $fileCount = 0;
            foreach ($names as $i => $origName) {
                $err = $errors[$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err !== UPLOAD_ERR_OK) {
                    throw new DomainException('One of the uploaded files failed to upload (code ' . (int) $err . ').');
                }
                $tmp = (string) ($tmpNames[$i] ?? '');
                if (!is_uploaded_file($tmp)) {
                    throw new DomainException('Invalid uploaded file reference.');
                }
                $plan = $manager->detectUploadedFileSchema($tmp, (string) $origName, (int) ($sizes[$i] ?? 0));
                $plans[] = $plan;
                $publicPlans[] = $stripInternalRowsForPreview($plan);
                $fileCount++;
                if ($fileCount >= 10) {
                    break;
                }
            }
            if (!$plans) {
                throw new DomainException('Please select at least one valid scheme file.');
            }

            $token = $savePreviewToken($plans, $adminId);
            $sendJson(['ok' => true, 'preview_token' => $token, 'plans' => $publicPlans]);

        case 'apply_upload':
            $token = (string) ($_POST['preview_token'] ?? '');
            $loaded = $loadPreviewToken($token, $adminId);
            if ($loaded === null) {
                throw new DomainException('Schema preview expired or is invalid. Upload the file again to preview.');
            }
            $importRows = ($_POST['import_rows'] ?? '0') === '1';
            $overridesRaw = (string) ($_POST['overrides_json'] ?? '{}');
            $overrides = json_decode($overridesRaw, true);
            if (!is_array($overrides)) {
                $overrides = [];
            }

            $planResults = [];
            $allOk = true;
            $totalCreated = 0;
            $totalCols = 0;
            $totalRows = 0;
            $allErrors = [];
            foreach ($loaded['plans'] as $pIdx => $plan) {
                $planOverride = is_array($overrides[$pIdx] ?? null) ? $overrides[$pIdx] : [];
                $res = $manager->applyUploadedSchemePlan($plan, [
                    'import_rows' => $importRows,
                    'table_overrides' => $planOverride,
                ], $adminId);
                $planResults[] = [
                    'source_file' => $plan['source_file'] ?? '',
                    'success' => $res['success'],
                    'tables_created' => $res['tables_created'],
                    'columns_added' => $res['columns_added'],
                    'rows_imported' => $res['rows_imported'],
                    'backup_file' => $res['backup_file'] ?? null,
                    'results' => $res['results'],
                    'errors' => $res['errors'],
                ];
                $totalCreated += $res['tables_created'];
                $totalCols += $res['columns_added'];
                $totalRows += $res['rows_imported'];
                if (!$res['success']) {
                    $allOk = false;
                    $allErrors = array_merge($allErrors, $res['errors']);
                }
            }
            @unlink($loaded['file']);
            $sendJson([
                'ok' => $allOk,
                'summary' => "$totalCreated table(s) created, $totalCols column(s) added, $totalRows row(s) imported.",
                'plan_results' => $planResults,
                'errors' => $allErrors,
                'diagnostics' => $manager->getDiagnostics(),
            ]);

        case 'create_backup':
            $backup = $manager->createDatabaseBackup('manual');
            $sendJson(['ok' => true, 'backup' => $backup, 'backups' => $manager->listBackups()]);

        case 'download_backup':
            $fileName = (string) ($_GET['file'] ?? '');
            $path = $manager->resolveBackupPath($fileName);
            if ($path === null) {
                $sendJson(['ok' => false, 'error' => 'Backup file not found.'], 404);
            }
            session_write_close();
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Length: ' . (int) filesize($path));
            header('Content-Disposition: attachment; filename="' . basename($path) . '"');
            readfile($path);
            exit;

        case 'restore_backup':
            $fileName = (string) ($_POST['file'] ?? '');
            $confirmed = ($_POST['confirm'] ?? '0') === '1';
            $result = $manager->restoreDatabaseBackup($fileName, $confirmed, $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result, 'backups' => $manager->listBackups()]);

        case 'rollback':
            $migrationId = (int) ($_POST['migration_id'] ?? 0);
            if ($migrationId < 1) {
                throw new DomainException('Choose a valid migration to roll back.');
            }
            $result = $manager->rollbackMigration($migrationId, $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result, 'diagnostics' => $manager->getDiagnostics()]);

        case 'export_data_bundle':
            $bundle = $manager->exportDataBundle();
            $json = json_encode($bundle, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            session_write_close();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Length: ' . strlen((string) $json));
            header('Content-Disposition: attachment; filename="freemilaan-data-bundle-' . gmdate('Ymd-His') . '.json"');
            echo $json;
            exit;

        case 'import_data_bundle':
            $file = $_FILES['data_bundle'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new DomainException('Choose a valid JSON data transfer bundle file.');
            }
            $tmp = (string) ($file['tmp_name'] ?? '');
            if (!is_uploaded_file($tmp)) {
                throw new DomainException('Invalid uploaded bundle file.');
            }
            $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                throw new DomainException('Only .json data transfer bundles created by FreeMilaan are accepted.');
            }
            $result = $manager->importDataBundle($tmp, $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result, 'diagnostics' => $manager->getDiagnostics()]);

        default:
            $sendJson(['ok' => false, 'error' => 'Unknown database manager action.'], 400);
    }
} catch (DomainException $exception) {
    $sendJson(['ok' => false, 'error' => $exception->getMessage()], 400);
} catch (Throwable $exception) {
    error_log('FreeMilaan db_manager_api error: ' . $exception->getMessage());
    $sendJson(['ok' => false, 'error' => 'The database management operation could not be completed. Check server error logs.'], 500);
}
