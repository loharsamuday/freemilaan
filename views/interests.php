<?php
$statement = $pdo->prepare(
    "SELECT i.id, i.status, i.created_at, u.id AS user_id, u.full_name
     FROM interests i
     JOIN users u ON u.id = i.sender_id AND u.status = 'active'
     WHERE i.recipient_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = ?)
       )
     ORDER BY i.created_at DESC
     LIMIT 100"
);
$statement->execute([$user['id'], $user['id'], $user['id']]);
$received = $statement->fetchAll();
$statement = $pdo->prepare(
    "SELECT i.status, i.created_at, u.id AS user_id, u.full_name
     FROM interests i
     JOIN users u ON u.id = i.recipient_id AND u.status = 'active'
     WHERE i.sender_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = ?)
       )
     ORDER BY i.created_at DESC
     LIMIT 100"
);
$statement->execute([$user['id'], $user['id'], $user['id']]);
$sent = $statement->fetchAll();
?>
<section class="page-heading"><span class="eyebrow">Connections begin here</span><h1>Your interests.</h1><p>Accept an interest to open a private conversation. It is always your choice.</p></section>
<div class="two-column"><section><h2>Received</h2><?php foreach ($received as $item): ?><article class="list-card"><div><strong><?= e($item['full_name']) ?></strong><span class="status"><?= e(ucfirst($item['status'])) ?></span></div><?php if ($item['status'] === 'pending'): ?><div class="card-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="respond_interest"><input type="hidden" name="interest_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="response" value="accepted"><button class="button button-small">Accept</button></form><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="respond_interest"><input type="hidden" name="interest_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="response" value="rejected"><button class="button button-light button-small">Decline</button></form></div><?php elseif ($item['status'] === 'accepted'): ?><a href="?page=messages&amp;with=<?= (int) $item['user_id'] ?>">Message connection →</a><?php endif; ?></article><?php endforeach; ?><?php if (!$received): ?><p class="muted">No received interests yet.</p><?php endif; ?></section>
<section><h2>Sent</h2><?php foreach ($sent as $item): ?><article class="list-card"><div><strong><?= e($item['full_name']) ?></strong><span class="status"><?= e(ucfirst($item['status'])) ?></span></div><?php if ($item['status'] === 'accepted'): ?><a href="?page=messages&amp;with=<?= (int) $item['user_id'] ?>">Message connection →</a><?php endif; ?></article><?php endforeach; ?><?php if (!$sent): ?><p class="muted">You have not sent an interest yet.</p><?php endif; ?></section></div>
