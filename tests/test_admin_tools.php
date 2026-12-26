<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/admin_moderation.php';

$emailPrefix = 'admin-tools-test-' . bin2hex(random_bytes(8));
$auditNote = $emailPrefix . '-audit';
$userIds = [];
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $createAccount = static function (string $suffix, string $role = 'user') use ($pdo, $emailPrefix, &$userIds): int {
        $statement = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $statement->execute([
            'Admin Tools Test',
            $emailPrefix . '-' . $suffix . '@example.test',
            password_hash('admin-tools-test-password', PASSWORD_DEFAULT),
            $role,
        ]);
        $userId = (int) $pdo->lastInsertId();
        $userIds[] = $userId;
        return $userId;
    };

    $errors = [];
    $assert(admin_query_text(['term' => '  search  '], 'term', 20, $errors) === 'search', 'Admin text filters should trim valid input.');
    $assert(admin_query_choice(['status' => 'invalid'], 'status', ['open', 'resolved'], 'open', $errors) === 'open', 'Invalid admin choices should fall back visibly.');
    $assert(count($errors) === 1, 'Invalid admin choices should produce a filter error.');
    $errors = [];
    $assert(admin_query_page(['page' => '0'], 'page', $errors) === 1 && count($errors) === 1, 'Invalid admin pages should be reported and reset safely.');

    for ($index = 1; $index <= 25; $index++) {
        $createAccount('member-' . sprintf('%02d', $index));
    }
    $pageOne = admin_paginated_result(
        $pdo,
        'SELECT COUNT(*) FROM users WHERE email LIKE ?',
        'SELECT id FROM users WHERE email LIKE ? ORDER BY id',
        [$emailPrefix . '-member-%@example.test'],
        1,
        20
    );
    $pageTwo = admin_paginated_result(
        $pdo,
        'SELECT COUNT(*) FROM users WHERE email LIKE ?',
        'SELECT id FROM users WHERE email LIKE ? ORDER BY id',
        [$emailPrefix . '-member-%@example.test'],
        2,
        20
    );
    $assert($pageOne['total'] === 25 && count($pageOne['rows']) === 20 && $pageOne['pages'] === 2, 'Admin pagination should report and return the first page.');
    $assert(count($pageTwo['rows']) === 5 && $pageTwo['page'] === 2, 'Admin pagination should return the remaining rows.');

    $moderatorId = $createAccount('moderator', 'moderator');
    $targetId = $createAccount('target');
    $adminId = $createAccount('administrator', 'admin');
    $pdo->prepare(
        'INSERT INTO admin_moderation_actions
            (moderator_id, target_user_id, action_type, note)
         VALUES (?, ?, ?, ?)'
    )->execute([$moderatorId, $targetId, 'test_moderator_action', $auditNote]);

    $assert(permanently_delete_account($pdo, $moderatorId, 'admin-tools-test-password'), 'Moderator deletion should preserve and anonymize its audit history.');
    $audit = $pdo->prepare('SELECT moderator_id FROM admin_moderation_actions WHERE note = ?');
    $audit->execute([$auditNote]);
    $assert($audit->fetchColumn() === null, 'Deleting a moderator should keep the audit row with no identifying moderator account.');

    $adminDeletionRejected = false;
    try {
        permanently_delete_account($pdo, $adminId, 'admin-tools-test-password');
    } catch (DomainException) {
        $adminDeletionRejected = true;
    }
    $assert($adminDeletionRejected, 'Administrator self-deletion should remain blocked.');

    echo "Admin tools tests passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->prepare('DELETE FROM admin_moderation_actions WHERE note = ?')->execute([$auditNote]);
    if ($userIds) {
        $delete = $pdo->prepare('DELETE FROM users WHERE id = ?');
        foreach ($userIds as $userId) {
            $delete->execute([$userId]);
        }
    }
}
