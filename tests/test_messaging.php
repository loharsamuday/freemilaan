<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/messaging.php';

$emailPrefix = 'messaging-test-' . bin2hex(random_bytes(8));
$userIds = [];
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $createAccount = static function (string $suffix) use ($pdo, $emailPrefix, &$userIds): int {
        $statement = $pdo->prepare('INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)');
        $statement->execute([
            'Messaging Test ' . $suffix,
            $emailPrefix . '-' . $suffix . '@example.test',
            password_hash('messaging-test-password', PASSWORD_DEFAULT),
        ]);
        $id = (int) $pdo->lastInsertId();
        $userIds[] = $id;
        return $id;
    };

    $senderId = $createAccount('sender');
    $recipientId = $createAccount('recipient');
    $pdo->prepare('INSERT INTO connections (user_one_id, user_two_id) VALUES (?, ?)')
        ->execute([min($senderId, $recipientId), max($senderId, $recipientId)]);

    $insert = $pdo->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?, ?, ?)');
    for ($index = 0; $index <= MESSAGES_PER_PAGE; $index++) {
        $fromId = $index % 2 === 0 ? $recipientId : $senderId;
        $toId = $fromId === $senderId ? $recipientId : $senderId;
        $insert->execute([$fromId, $toId, sprintf('message-%02d', $index)]);
    }

    $connections = messaging_connections($pdo, $senderId);
    $assert(count($connections) === 1, 'Messaging inbox should list each active connection once.');
    $assert($connections[0]['last_message'] === 'message-50', 'Inbox should show the newest message preview.');
    $assert((int) $connections[0]['unread_count'] === 26, 'Inbox should count unread incoming messages only.');

    $latestPage = message_history($pdo, $senderId, $recipientId, 1);
    $assert($latestPage['total'] === 51 && $latestPage['pages'] === 2, 'Message history should calculate page totals.');
    $assert(count($latestPage['rows']) === MESSAGES_PER_PAGE, 'The newest message page should be capped at the configured page size.');
    $assert($latestPage['rows'][0]['body'] === 'message-01' && $latestPage['rows'][49]['body'] === 'message-50', 'Newest-page messages should render oldest to newest.');

    $olderPage = message_history($pdo, $senderId, $recipientId, 2);
    $assert($olderPage['page'] === 2 && count($olderPage['rows']) === 1, 'Older-page navigation should return remaining history.');
    $assert($olderPage['rows'][0]['body'] === 'message-00', 'Older-page history should retain chronological order.');
    $clampedPage = message_history($pdo, $senderId, $recipientId, 99);
    $assert($clampedPage['page'] === 2, 'Out-of-range history pages should clamp to the final page.');

    $pageInput = parse_message_page(['message_page' => ['invalid']]);
    $assert($pageInput['page'] === 1 && !$pageInput['valid'], 'Malformed message-page input should be reported and reset safely.');

    $rateLimitRejected = false;
    try {
        enforce_message_rate_limit($pdo, $senderId);
    } catch (DomainException) {
        $rateLimitRejected = true;
    }
    $assert($rateLimitRejected, 'Sending above the per-minute message limit should be rejected.');

    echo "Messaging tests passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($userIds) {
        $delete = $pdo->prepare('DELETE FROM users WHERE id = ?');
        foreach ($userIds as $userId) {
            $delete->execute([$userId]);
        }
    }
}
