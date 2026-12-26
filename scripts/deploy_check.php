<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/deployment_manager.php';

$root = dirname(__DIR__);
$errors = [];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$checked = 0;
foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (str_starts_with($rel, '.git/') || str_starts_with($rel, 'vendor/') || str_starts_with($rel, 'uploads/')) {
        continue;
    }
    $cmd = [PHP_BINARY, '-l', $file->getPathname()];
    $pipes = [];
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($proc)) {
        $errors[] = "Could not invoke PHP linter for $rel";
        continue;
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    $checked++;
    if ($code !== 0) {
        $errors[] = trim($err !== '' ? $err : $out);
    }
}

echo "Linted $checked PHP file(s).\n";
if ($errors) {
    foreach ($errors as $e) {
        fwrite(STDERR, "[LINT FAIL] $e\n");
    }
    exit(1);
}

$manager = new DeploymentManager(db_connection());
$backup = $manager->createReleaseBackup('pre-push');
echo 'Local release backup created: ' . $backup['file_name'] . ' (' . $backup['files'] . ' files, ' . format_bytes((int) $backup['size']) . ")\n";
exit(0);
