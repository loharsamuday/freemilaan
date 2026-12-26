<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/deployment_manager.php';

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
$readActions = ['status', 'preview', 'history', 'local_tests'];

if (!in_array($action, $readActions, true)) {
    if ($method !== 'POST') {
        $sendJson(['ok' => false, 'error' => 'POST method required.'], 405);
    }
    $submittedCsrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($submittedCsrf) || !hash_equals(csrf_token(), $submittedCsrf)) {
        $sendJson(['ok' => false, 'error' => 'Invalid or expired CSRF token. Refresh and retry.'], 419);
    }
}

$manager = new DeploymentManager($pdo);
$adminId = (int) $admin['id'];

try {
    switch ($action) {
        case 'status':
            $sendJson([
                'ok' => true,
                'is_local' => $manager->isLocalHostAllowed(),
                'project_root' => $manager->getProjectRoot(),
                'git' => $manager->getGitStatus(),
                'config' => $manager->getPublicDeployConfig(),
                'last_deploy' => $manager->getLastDeployedRecord(),
                'pending' => $manager->getPendingChanges(),
                'backups' => $manager->listReleaseBackups(),
                'history' => $manager->getDeploymentHistory(20),
            ]);

        case 'preview':
            $sendJson([
                'ok' => true,
                'preview' => $manager->getPendingChanges(),
                'excluded_rules' => $manager->getExcludedPatterns(),
            ]);

        case 'history':
            $sendJson(['ok' => true, 'history' => $manager->getDeploymentHistory(50)]);

        case 'local_tests':
            $sendJson(['ok' => true, 'report' => $manager->runLocalDiagnostics()]);

        case 'test_ftp':
            $overrides = [];
            foreach (['ftp_host', 'ftp_port', 'ftp_protocol', 'ftp_username', 'ftp_password', 'ftp_target_dir'] as $field) {
                if (array_key_exists($field, $_POST)) {
                    $overrides[$field] = $_POST[$field];
                }
            }
            if (array_key_exists('ftp_passive', $_POST)) {
                $overrides['ftp_passive'] = ($_POST['ftp_passive'] ?? '1') === '1';
            }
            $sendJson(['ok' => true, 'ftp' => $manager->testFtpConnection($overrides)]);

        case 'clear_deploy_config':
            $result = $manager->clearDeployConfig();
            $sendJson(['ok' => true, 'result' => $result]);

        case 'create_backup':
            $backup = $manager->createReleaseBackup('manual');
            $sendJson(['ok' => true, 'backup' => $backup, 'backups' => $manager->listReleaseBackups()]);

        case 'save_deploy_config':
            $result = $manager->saveDeployConfig([
                'github_repo_url' => $_POST['github_repo_url'] ?? '',
                'production_branch' => $_POST['production_branch'] ?? 'main',
                'live_site_url' => $_POST['live_site_url'] ?? '',
                'local_site_url' => $_POST['local_site_url'] ?? 'http://localhost/shaadi',
                'ftp_host' => $_POST['ftp_host'] ?? '',
                'ftp_port' => $_POST['ftp_port'] ?? 21,
                'ftp_protocol' => $_POST['ftp_protocol'] ?? 'ftps',
                'ftp_username' => $_POST['ftp_username'] ?? '',
                'ftp_password' => $_POST['ftp_password'] ?? '',
                'ftp_target_dir' => $_POST['ftp_target_dir'] ?? '',
                'ftp_passive' => ($_POST['ftp_passive'] ?? '1') === '1',
            ]);
            $sendJson(['ok' => true, 'result' => $result]);

        case 'git_setup':
            $result = $manager->gitInitializeAndConfigure([
                'git_user_name' => $_POST['git_user_name'] ?? '',
                'git_user_email' => $_POST['git_user_email'] ?? '',
                'github_repo_url' => $_POST['github_repo_url'] ?? '',
                'production_branch' => $_POST['production_branch'] ?? 'main',
            ]);
            $sendJson(['ok' => true, 'result' => $result]);

        case 'git_commit':
            $result = $manager->gitCommitAll((string) ($_POST['commit_message'] ?? 'Website update'), $adminId);
            $sendJson(['ok' => true, 'result' => $result]);

        case 'git_commit_push':
            $result = $manager->oneClickCommitAndPush([
                'branch' => $_POST['branch'] ?? 'main',
                'commit_message' => $_POST['commit_message'] ?? 'Website update',
                'github_token' => $_POST['github_token'] ?? '',
            ], $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result]);

        case 'git_push':
            $branch = trim((string) ($_POST['branch'] ?? 'main'));
            $result = $manager->gitPushProduction($branch, $adminId, (string) ($_POST['github_token'] ?? ''));
            $sendJson(['ok' => $result['success'], 'result' => $result]);

        case 'deploy_now':
            $result = $manager->deployViaFtp([
                'confirm' => ($_POST['confirm'] ?? '0') === '1',
                'allow_delete' => ($_POST['allow_delete'] ?? '0') === '1',
                'allow_uncommitted' => ($_POST['allow_uncommitted'] ?? '0') === '1',
            ], $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result]);

        case 'rollback':
            $backupFile = (string) ($_POST['backup_file'] ?? '');
            $pushFtp = ($_POST['upload_to_ftp'] ?? '0') === '1';
            $result = $manager->rollbackRelease($backupFile, $pushFtp, $adminId);
            $sendJson(['ok' => $result['success'], 'result' => $result]);

        case 'verify_site':
            $url = (string) ($_POST['site_url'] ?? '');
            $result = $manager->runDeploymentVerification($url, $adminId);
            $sendJson(['ok' => $result['ok'], 'report' => $result]);

        default:
            $sendJson(['ok' => false, 'error' => 'Unknown deployment action.'], 400);
    }
} catch (DomainException $exception) {
    $sendJson(['ok' => false, 'error' => $exception->getMessage()], 400);
} catch (Throwable $exception) {
    error_log('FreeMilaan deploy_api error: ' . $exception->getMessage());
    $sendJson(['ok' => false, 'error' => 'Deployment operation could not be completed. Check server error logs.'], 500);
}
