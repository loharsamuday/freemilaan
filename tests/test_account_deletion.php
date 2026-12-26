<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$emailPrefix = 'account-delete-test-' . bin2hex(random_bytes(8));
$userIds = [];
$photoPath = null;
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $createAccount = static function (string $suffix, string $role = 'user') use ($pdo, $emailPrefix, &$userIds): int {
        $email = $emailPrefix . '-' . $suffix . '@example.test';
        $statement = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $statement->execute(['Account Deletion Test', $email, password_hash('deletion-test-password', PASSWORD_DEFAULT), $role]);
        $userId = (int) $pdo->lastInsertId();
        $userIds[] = $userId;
        return $userId;
    };

    $userId = $createAccount('member');
    $pdo->prepare('INSERT INTO profiles (user_id, gender, birth_date) VALUES (?, ?, ?)')->execute([$userId, 'woman', '1990-01-01']);
    $pdo->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?, ?, ?)')
        ->execute([$userId, $userId, 'account-deletion-test']);
    $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)')->execute([$emailPrefix . '-member@example.test', '127.0.0.1']);

    $directory = profile_photo_directory();
    $fileName = bin2hex(random_bytes(24)) . '.png';
    $photoPath = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (file_put_contents($photoPath, 'account deletion photo fixture') === false) {
        throw new RuntimeException('Could not create the private photo fixture.');
    }
    $pdo->prepare('INSERT INTO profile_photos (user_id, file_name, mime_type, file_size, is_primary) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $fileName, 'image/png', filesize($photoPath), 1]);

    $deleted = permanently_delete_account($pdo, $userId, 'deletion-test-password');
    $assert($deleted, 'Account deletion should clean up all private photo files.');
    $assert(!is_file($photoPath), 'Account deletion should remove the private photo.');
    $statement = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
    $statement->execute([$userId]);
    $assert((int) $statement->fetchColumn() === 0, 'Account deletion should remove the user.');
    $statement = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE body = 'account-deletion-test'");
    $statement->execute();
    $assert((int) $statement->fetchColumn() === 0, 'Account deletion should remove message history.');
    $statement = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ?');
    $statement->execute([$emailPrefix . '-member@example.test']);
    $assert((int) $statement->fetchColumn() === 0, 'Account deletion should remove sign-in attempt records.');

    $wrongPasswordId = $createAccount('wrong-password');
    $wrongPasswordRejected = false;
    try {
        permanently_delete_account($pdo, $wrongPasswordId, 'incorrect-password');
    } catch (DomainException) {
        $wrongPasswordRejected = true;
    }
    $assert($wrongPasswordRejected, 'A wrong current password should prevent account deletion.');
    $statement = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
    $statement->execute([$wrongPasswordId]);
    $assert((int) $statement->fetchColumn() === 1, 'A rejected deletion should leave the account intact.');

    $adminId = $createAccount('administrator', 'admin');
    $adminDeletionRejected = false;
    try {
        permanently_delete_account($pdo, $adminId, 'deletion-test-password');
    } catch (DomainException) {
        $adminDeletionRejected = true;
    }
    $assert($adminDeletionRejected, 'Administrator accounts should not be self-deletable.');

    echo "Account deletion tests passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($photoPath && is_file($photoPath)) {
        unlink($photoPath);
    }
    if ($photoPath) {
        foreach (glob($photoPath . '.deleting-*') ?: [] as $quarantinedPath) {
            if (is_file($quarantinedPath)) {
                unlink($quarantinedPath);
            }
        }
    }
    if ($userIds) {
        $delete = $pdo->prepare('DELETE FROM users WHERE id = ?');
        foreach ($userIds as $userId) {
            $delete->execute([$userId]);
        }
    }
}
