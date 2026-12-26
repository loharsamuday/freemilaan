<?php
require_once __DIR__ . '/../app/messaging.php';

$recipientId = filter_input(INPUT_GET, 'with', FILTER_VALIDATE_INT);
$recipientRequested = array_key_exists('with', $_GET);
$messagePageInput = parse_message_page($_GET);
$messagePage = $messagePageInput['page'];
$connectionList = [];
$history = null;

if ($recipientRequested && !$recipientId) {
    $conversationError = 'That conversation link is invalid.';
} elseif ($recipientId) {
    if (!messaging_can_access_conversation($pdo, (int) $user['id'], $recipientId)) {
        $conversationError = 'Messages are available only to active, unblocked connections.';
        $recipientId = null;
    } else {
        $pdo->prepare(
            'UPDATE messages SET read_at = NOW()
             WHERE sender_id = ? AND recipient_id = ? AND read_at IS NULL'
        )->execute([$recipientId, $user['id']]);
        $history = message_history($pdo, (int) $user['id'], $recipientId, $messagePage);
    }
}

$connectionList = messaging_connections($pdo, (int) $user['id']);
?>
<section class="page-heading"><span class="eyebrow">Private conversations</span><h1>Messages.</h1><p>Only you and your accepted, unblocked connection can see your conversation.</p></section>
<?php if (!$messagePageInput['valid']): ?><p class="notice notice-error messages-filter-error" role="status">That message page number is invalid. Showing the latest messages.</p><?php endif; ?>
<?php if (isset($conversationError)): ?><p class="notice notice-error messages-filter-error" role="status"><?= e($conversationError) ?></p><?php endif; ?>
<div class="messages-layout">
    <aside class="connection-list">
        <h2>Connections</h2>
        <?php foreach ($connectionList as $connection): ?>
            <a class="connection-item <?= $recipientId === (int) $connection['id'] ? 'selected' : '' ?>" href="?page=messages&amp;with=<?= (int) $connection['id'] ?>">
                <span class="connection-name"><?= e($connection['full_name']) ?><?php if ((int) $connection['unread_count'] > 0): ?> <span class="unread-count" aria-label="<?= (int) $connection['unread_count'] ?> unread messages"><?= (int) $connection['unread_count'] ?></span><?php endif; ?></span>
                <?php if ($connection['last_message'] !== null): ?>
                    <span class="connection-preview"><?= e(mb_strimwidth(str_replace(["\r", "\n", "\t"], ' ', trim($connection['last_message'])), 0, 72, '…', 'UTF-8')) ?></span>
                    <time><?= e($connection['last_message_at']) ?></time>
                <?php else: ?>
                    <span class="connection-preview">No messages yet</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
        <?php if (!$connectionList): ?><p class="muted">Accept an interest to start a conversation.</p><?php endif; ?>
    </aside>
    <section class="conversation">
        <?php if ($recipientId && $history !== null): ?>
            <?php
            $recipient = null;
            foreach ($connectionList as $connection) {
                if ((int) $connection['id'] === $recipientId) {
                    $recipient = $connection;
                    break;
                }
            }
            ?>
            <header class="conversation-header">
                <div><span class="eyebrow">Private conversation</span><h2><?= e($recipient['full_name'] ?? 'Connection') ?></h2></div>
                <div class="conversation-tools">
                    <form method="post" action="?page=messages&amp;with=<?= $recipientId ?>" data-confirm="Block this member? You will no longer see each other's profiles or be able to message.">
                        <?= csrf_field() ?><input type="hidden" name="action" value="block_user"><input type="hidden" name="blocked_id" value="<?= $recipientId ?>"><input type="hidden" name="return_page" value="messages"><input type="hidden" name="return_with" value="<?= $recipientId ?>">
                        <button class="text-action" type="submit">Block</button>
                    </form>
                    <details class="report-menu">
                        <summary>Report</summary>
                        <form method="post" action="?page=messages&amp;with=<?= $recipientId ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="report_user"><input type="hidden" name="reported_id" value="<?= $recipientId ?>"><input type="hidden" name="return_page" value="messages"><input type="hidden" name="return_with" value="<?= $recipientId ?>">
                            <label>What concerns you?<textarea name="reason" required maxlength="1000" placeholder="Describe the messages or behavior you want reviewed"></textarea></label>
                            <button class="text-action" type="submit">Submit report</button>
                        </form>
                    </details>
                </div>
            </header>
            <?php if ($history['total'] > 0): ?>
                <?php if ($history['pages'] > 1): ?>
                    <nav class="message-pagination" aria-label="Message history pages">
                        <?php if ($history['page'] < $history['pages']): ?><a href="?page=messages&amp;with=<?= $recipientId ?>&amp;message_page=<?= $history['page'] + 1 ?>">Older messages</a><?php endif; ?>
                        <span>Page <?= $history['page'] ?> of <?= $history['pages'] ?></span>
                        <?php if ($history['page'] > 1): ?><a href="?page=messages&amp;with=<?= $recipientId ?>&amp;message_page=<?= $history['page'] - 1 ?>">Newer messages</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
                <div class="message-list" id="message-history">
                    <?php foreach ($history['rows'] as $item): ?>
                        <article class="message-bubble <?= (int) $item['sender_id'] === (int) $user['id'] ? 'mine' : '' ?>">
                            <strong><?= e($item['full_name']) ?></strong>
                            <p><?= nl2br(e($item['body'])) ?></p>
                            <time datetime="<?= e($item['created_at']) ?>"><?= e($item['created_at']) ?></time>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><span>♡</span><h3>Start the conversation</h3><p>Send a kind first message. You can block or report this connection at any time.</p></div>
            <?php endif; ?>
            <form method="post" action="?page=messages&amp;with=<?= $recipientId ?>" class="compose-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="send_message"><input type="hidden" name="recipient_id" value="<?= $recipientId ?>">
                <label class="sr-only" for="message-body">Write a message</label><textarea id="message-body" name="body" maxlength="2000" required placeholder="Write a kind message..."></textarea><button class="button">Send</button>
                <span class="muted message-limit-hint">Up to <?= MESSAGE_SEND_LIMIT_PER_MINUTE ?> messages per minute</span>
            </form>
        <?php else: ?>
            <div class="empty-state"><span>♡</span><h2>Choose a connection</h2><p>Select someone from your connections to view your conversation.</p></div>
        <?php endif; ?>
    </section>
</div>
