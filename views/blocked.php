<?php
$statement = $pdo->prepare(
    'SELECT u.id, u.full_name, u.status, b.created_at
     FROM blocked_users b
     JOIN users u ON u.id = b.blocked_id
     WHERE b.blocker_id = ?
     ORDER BY b.created_at DESC
     LIMIT 100'
);
$statement->execute([$user['id']]);
$blockedUsers = $statement->fetchAll();
?>
<section class="page-heading"><span class="eyebrow">Your privacy</span><h1>Blocked accounts.</h1><p>Blocked members cannot see your profile in discovery or message you. You can unblock them at any time.</p></section>
<?php if ($blockedUsers): ?>
    <section class="section blocked-list">
        <?php foreach ($blockedUsers as $blocked): ?>
            <article class="list-card"><div><strong><?= e($blocked['full_name']) ?></strong><p class="muted"><?= e(ucfirst($blocked['status'])) ?> · blocked <?= e($blocked['created_at']) ?></p></div><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unblock_user"><input type="hidden" name="blocked_id" value="<?= (int) $blocked['id'] ?>"><button class="button button-light button-small" type="submit">Unblock</button></form></article>
        <?php endforeach; ?>
    </section>
<?php else: ?>
    <div class="empty-state"><span>♡</span><h2>No blocked accounts</h2><p>Members you block will appear here.</p><a class="button" href="?page=search">Discover profiles</a></div>
<?php endif; ?>
