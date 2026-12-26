<?php
declare(strict_types=1);

const MESSAGES_PER_PAGE = 50;
const MESSAGE_SEND_LIMIT_PER_MINUTE = 12;

function parse_message_page(array $query): array
{
    $rawPage = $query['message_page'] ?? '1';
    $page = is_string($rawPage) ? filter_var(trim($rawPage), FILTER_VALIDATE_INT) : false;
    if ($page === false || $page < 1 || $page > 1000000) {
        return ['page' => 1, 'valid' => false];
    }

    return ['page' => $page, 'valid' => true];
}

function messaging_connections(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT u.id, u.full_name,
                (SELECT m.body
                 FROM messages m
                 WHERE (m.sender_id = u.id AND m.recipient_id = ?)
                    OR (m.sender_id = ? AND m.recipient_id = u.id)
                 ORDER BY m.created_at DESC, m.id DESC
                 LIMIT 1) AS last_message,
                (SELECT m.created_at
                 FROM messages m
                 WHERE (m.sender_id = u.id AND m.recipient_id = ?)
                    OR (m.sender_id = ? AND m.recipient_id = u.id)
                 ORDER BY m.created_at DESC, m.id DESC
                 LIMIT 1) AS last_message_at,
                (SELECT COUNT(*)
                 FROM messages m
                 WHERE m.sender_id = u.id AND m.recipient_id = ? AND m.read_at IS NULL) AS unread_count
         FROM connections c
         JOIN users u ON u.id = IF(c.user_one_id = ?, c.user_two_id, c.user_one_id)
         WHERE (c.user_one_id = ? OR c.user_two_id = ?)
           AND u.status = \'active\'
           AND NOT EXISTS (
               SELECT 1 FROM blocked_users b
               WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
                  OR (b.blocker_id = u.id AND b.blocked_id = ?)
           )
         ORDER BY last_message_at DESC, u.full_name'
    );
    $statement->execute([
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
        $userId,
    ]);

    return $statement->fetchAll();
}

function message_history(PDO $pdo, int $userId, int $recipientId, int $requestedPage): array
{
    $conditions = '(m.sender_id = ? AND m.recipient_id = ?) OR (m.sender_id = ? AND m.recipient_id = ?)';
    $params = [$userId, $recipientId, $recipientId, $userId];
    $countStatement = $pdo->prepare('SELECT COUNT(*) FROM messages m WHERE ' . $conditions);
    $countStatement->execute($params);
    $total = (int) $countStatement->fetchColumn();
    $pages = max(1, (int) ceil($total / MESSAGES_PER_PAGE));
    $page = min(max($requestedPage, 1), $pages);
    $offset = ($page - 1) * MESSAGES_PER_PAGE;

    $statement = $pdo->prepare(
        'SELECT m.id, m.sender_id, m.recipient_id, m.body, m.read_at, m.created_at, u.full_name
         FROM messages m
         JOIN users u ON u.id = m.sender_id
         WHERE ' . $conditions . '
         ORDER BY m.created_at DESC, m.id DESC
         LIMIT ? OFFSET ?'
    );
    foreach (array_merge($params, [MESSAGES_PER_PAGE, $offset]) as $index => $value) {
        $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->execute();

    return [
        'rows' => array_reverse($statement->fetchAll()),
        'total' => $total,
        'page' => $page,
        'pages' => $pages,
    ];
}

function messaging_can_access_conversation(PDO $pdo, int $viewerId, int $recipientId): bool
{
    if ($recipientId < 1 || $recipientId === $viewerId) {
        return false;
    }

    $pair = [min($viewerId, $recipientId), max($viewerId, $recipientId)];
    $allowed = $pdo->prepare(
        "SELECT 1 FROM connections c
         JOIN users u ON u.id = ?
         WHERE c.user_one_id = ? AND c.user_two_id = ? AND u.status = 'active'"
    );
    $allowed->execute([$recipientId, $pair[0], $pair[1]]);
    if (!$allowed->fetchColumn()) {
        return false;
    }

    $blocked = $pdo->prepare(
        'SELECT 1 FROM blocked_users
         WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)'
    );
    $blocked->execute([$viewerId, $recipientId, $recipientId, $viewerId]);
    return !$blocked->fetchColumn();
}

function enforce_message_rate_limit(PDO $pdo, int $senderId): void
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM messages
         WHERE sender_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)'
    );
    $statement->execute([$senderId]);
    if ((int) $statement->fetchColumn() >= MESSAGE_SEND_LIMIT_PER_MINUTE) {
        throw new DomainException('You have sent several messages recently. Please wait a minute before sending another.');
    }
}
