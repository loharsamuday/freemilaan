<?php
require_once __DIR__ . '/../app/matching.php';

$userId = (int) $user['id'];
$isModerator = in_array($user['role'] ?? 'user', ['admin', 'moderator'], true);

$statement = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
$statement->execute([$userId]);
$profile = $statement->fetch() ?: [];

$profileStatus = $profile['moderation_status'] ?? 'pending';
$isVisible = ($profile['visibility'] ?? 'visible') === 'visible';
$profileStatusLabel = [
    'pending' => 'Awaiting review',
    'approved' => $isVisible ? 'Published' : 'Hidden',
    'rejected' => 'Needs changes',
][$profileStatus] ?? 'Under review';
$profileStatusKey = $profileStatus === 'approved' ? ($isVisible ? 'approved' : 'deactivated') : $profileStatus;

$statement = $pdo->prepare(
    'SELECT id, moderation_status, is_primary
     FROM profile_photos
     WHERE user_id = ?
     ORDER BY is_primary DESC, (moderation_status = \'approved\') DESC, created_at DESC, id DESC'
);
$statement->execute([$userId]);
$myPhotos = $statement->fetchAll();
$photoCount = count($myPhotos);
$myAvatarPhotoId = $myPhotos ? (int) $myPhotos[0]['id'] : null;

$statement = $pdo->prepare('SELECT * FROM partner_preferences WHERE user_id = ?');
$statement->execute([$userId]);
$preferences = $statement->fetch() ?: [
    'gender' => 'any',
    'min_age' => null,
    'max_age' => null,
    'min_height_cm' => null,
    'max_height_cm' => null,
    'country' => '',
    'education' => '',
    'occupation' => '',
    'marital_status' => 'any',
    'religion' => '',
    'community' => '',
];
$hasPreferences = profile_matching_preferences_active($preferences);

$statement = $pdo->prepare(
    "SELECT COUNT(*)
     FROM interests i
     JOIN users u ON u.id = i.sender_id AND u.status = 'active'
     WHERE i.recipient_id = ? AND i.status = 'pending'
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = i.recipient_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = i.recipient_id)
       )"
);
$statement->execute([$userId]);
$pendingCount = (int) $statement->fetchColumn();

$statement = $pdo->prepare(
    "SELECT COUNT(*)
     FROM interests i
     JOIN users u ON u.id = i.recipient_id AND u.status = 'active'
     WHERE i.sender_id = ? AND i.status = 'pending'
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = i.sender_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = i.sender_id)
       )"
);
$statement->execute([$userId]);
$sentPendingCount = (int) $statement->fetchColumn();

$statement = $pdo->prepare(
    "SELECT COUNT(*)
     FROM messages m
     JOIN users u ON u.id = m.sender_id AND u.status = 'active'
     JOIN connections c ON c.user_one_id = LEAST(m.sender_id, m.recipient_id)
                       AND c.user_two_id = GREATEST(m.sender_id, m.recipient_id)
     WHERE m.recipient_id = ? AND m.read_at IS NULL
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = m.recipient_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = m.recipient_id)
       )"
);
$statement->execute([$userId]);
$unreadCount = (int) $statement->fetchColumn();

$statement = $pdo->prepare(
    "SELECT COUNT(*)
     FROM connections c
     JOIN users u ON u.id = IF(c.user_one_id = ?, c.user_two_id, c.user_one_id) AND u.status = 'active'
     WHERE (c.user_one_id = ? OR c.user_two_id = ?)
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = ?)
       )"
);
$statement->execute([$userId, $userId, $userId, $userId, $userId]);
$connectionCount = (int) $statement->fetchColumn();

$statement = $pdo->prepare(
    "SELECT COUNT(*)
     FROM saved_profiles s
     JOIN users u ON u.id = s.profile_user_id AND u.status = 'active'
     JOIN profiles p ON p.user_id = u.id
         AND p.visibility = 'visible' AND p.moderation_status = 'approved'
     WHERE s.user_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = s.user_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = s.user_id)
       )"
);
$statement->execute([$userId]);
$savedCount = (int) $statement->fetchColumn();

$statement = $pdo->prepare('SELECT COUNT(*) FROM profile_views WHERE profile_user_id = ?');
$statement->execute([$userId]);
$profileViews = (int) $statement->fetchColumn();

$statement = $pdo->prepare(
    "SELECT u.id, u.full_name, p.city, p.country, v.last_viewed_at,
            (SELECT ph.id FROM profile_photos ph
             WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = 'approved'
             LIMIT 1) AS photo_id
     FROM profile_views v
     JOIN users u ON u.id = v.viewer_id AND u.status = 'active'
     JOIN profiles p ON p.user_id = u.id AND p.visibility = 'visible' AND p.moderation_status = 'approved'
     WHERE v.profile_user_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = v.profile_user_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = v.profile_user_id)
       )
     ORDER BY v.last_viewed_at DESC
     LIMIT 6"
);
$statement->execute([$userId]);
$recentViewers = $statement->fetchAll();

$statement = $pdo->prepare(
    "SELECT u.id, u.full_name, p.city, p.country, v.last_viewed_at,
            (SELECT ph.id FROM profile_photos ph
             WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = 'approved'
             LIMIT 1) AS photo_id
     FROM profile_views v
     JOIN users u ON u.id = v.profile_user_id AND u.status = 'active'
     JOIN profiles p ON p.user_id = u.id AND p.visibility = 'visible' AND p.moderation_status = 'approved'
     WHERE v.viewer_id = ?
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = v.viewer_id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = v.viewer_id)
       )
     ORDER BY v.last_viewed_at DESC
     LIMIT 6"
);
$statement->execute([$userId]);
$recentProfiles = $statement->fetchAll();

$statement = $pdo->prepare(
    "SELECT u.id, u.full_name, p.gender,
            TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) AS age,
            p.height_cm, p.marital_status, p.city, p.country, p.education,
            p.occupation, p.religion, p.community,
            (SELECT ph.id FROM profile_photos ph
             WHERE ph.user_id = u.id AND ph.is_primary = 1 AND ph.moderation_status = 'approved'
             LIMIT 1) AS photo_id
     FROM users u
     JOIN profiles p ON p.user_id = u.id
     WHERE u.id <> ? AND u.status = 'active'
       AND p.visibility = 'visible' AND p.moderation_status = 'approved'
       AND NOT EXISTS (
           SELECT 1 FROM blocked_users b
           WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = ?)
       )
     ORDER BY u.created_at DESC
     LIMIT 30"
);
$statement->execute([$userId, $userId, $userId]);
$suggestedCandidates = [];
foreach ($statement->fetchAll() as $candidate) {
    $candidate['match'] = calculate_profile_match($candidate, $preferences);
    $suggestedCandidates[] = $candidate;
}
if ($hasPreferences) {
    usort($suggestedCandidates, static function (array $first, array $second): int {
        return ($second['match']['score'] ?? -1) <=> ($first['match']['score'] ?? -1);
    });
}
$suggestedProfiles = array_slice($suggestedCandidates, 0, 3);

$hasText = static fn(string $key): bool => isset($profile[$key]) && trim((string) $profile[$key]) !== '';
$checklist = [
    ['label' => 'Add your city or country', 'done' => $hasText('city') || $hasText('country'), 'href' => '?page=profile'],
    ['label' => 'Share your education', 'done' => $hasText('education'), 'href' => '?page=profile'],
    ['label' => 'Add your occupation', 'done' => $hasText('occupation'), 'href' => '?page=profile'],
    ['label' => 'Add height or marital status', 'done' => !empty($profile['height_cm']) || $hasText('marital_status'), 'href' => '?page=profile'],
    ['label' => 'Write a short introduction', 'done' => $hasText('about_me'), 'href' => '?page=profile'],
    ['label' => 'List hobbies and interests', 'done' => $hasText('interests'), 'href' => '?page=profile'],
    ['label' => 'Describe what you are looking for', 'done' => $hasText('partner_expectations'), 'href' => '?page=profile'],
    ['label' => 'Share family or language details', 'done' => $hasText('family_type') || $hasText('family_values') || $hasText('languages'), 'href' => '?page=profile'],
    ['label' => 'Upload at least one photo', 'done' => $photoCount > 0, 'href' => '?page=profile'],
    ['label' => 'Set partner preferences', 'done' => $hasPreferences, 'href' => '?page=preferences'],
];
$completedCount = count(array_filter($checklist, static fn(array $item): bool => $item['done']));
$totalChecklist = count($checklist);
$completionPercent = (int) round(($completedCount * 100) / $totalChecklist);
$pendingChecklist = array_values(array_filter($checklist, static fn(array $item): bool => !$item['done']));
$nextStep = $pendingChecklist[0] ?? null;

$ringCircumference = 2 * M_PI * 28;
$ringOffset = $ringCircumference * (1 - $completionPercent / 100);

$fullName = trim((string) ($user['full_name'] ?? 'Member'));
$firstName = preg_split('/\s+/', $fullName)[0] ?: $fullName;
$userInitial = mb_strtoupper(mb_substr($fullName, 0, 1));

$heroSubtitle = match ($profileStatus) {
    'approved' => $isVisible
        ? 'Your profile is live in discovery. Check in on your latest matches, interests, and messages.'
        : 'Your profile is currently hidden from discovery. Switch it back to visible whenever you are ready.',
    'rejected' => 'Our moderation team requested a few updates before publishing your profile.',
    default => 'Your profile is awaiting moderation review. Adding a few more details now helps make a great first impression.',
};

$formatVisitDate = static function (?string $timestamp): string {
    if (!$timestamp) {
        return '';
    }
    try {
        $date = new DateTimeImmutable($timestamp);
        $today = new DateTimeImmutable('today');
        $diffDays = (int) $today->diff(new DateTimeImmutable($date->format('Y-m-d')))->format('%r%a');
        if ($diffDays === 0) {
            return 'Today · ' . $date->format('g:i A');
        }
        if ($diffDays === -1) {
            return 'Yesterday';
        }
        if ($diffDays < 0 && $diffDays >= -6) {
            return abs($diffDays) . ' days ago';
        }
        return $date->format('M j, Y');
    } catch (Throwable) {
        return (string) $timestamp;
    }
};
?>
<div class="dashboard-shell">
    <section class="dash-hero">
        <div class="dash-hero-main">
            <div class="dash-avatar">
                <?php if ($myAvatarPhotoId): ?>
                    <img src="photo.php?id=<?= $myAvatarPhotoId ?>" alt="Your profile photo" decoding="async">
                <?php else: ?>
                    <span><?= e($userInitial) ?></span>
                <?php endif; ?>
            </div>
            <div class="dash-hero-copy">
                <div class="dash-eyebrow-row">
                    <span class="eyebrow">Your space</span>
                    <span class="status status-<?= e($profileStatusKey) ?>"><?= e($profileStatusLabel) ?></span>
                </div>
                <h1>Good to see you, <?= e($firstName) ?>.</h1>
                <p><?= e($heroSubtitle) ?></p>
                <div class="dash-hero-actions">
                    <?php if ($completionPercent < 100): ?>
                        <a class="button" href="?page=profile">Complete profile</a>
                        <a class="button button-light" href="?page=matches">Explore matches</a>
                    <?php else: ?>
                        <a class="button" href="?page=matches">Explore matches</a>
                        <a class="button button-light" href="?page=profile">Edit profile</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <aside class="dash-completion-card" aria-label="Profile completeness">
            <div class="dash-progress-row">
                <div class="dash-ring" aria-hidden="true">
                    <svg viewBox="0 0 68 68">
                        <circle class="dash-ring-track" cx="34" cy="34" r="28"></circle>
                        <circle class="dash-ring-fill" cx="34" cy="34" r="28" stroke-dasharray="<?= number_format($ringCircumference, 2, '.', '') ?>" stroke-dashoffset="<?= number_format($ringOffset, 2, '.', '') ?>"></circle>
                    </svg>
                    <span><?= $completionPercent ?>%</span>
                </div>
                <div class="dash-completion-copy">
                    <strong>Profile completeness</strong>
                    <p><?= $completedCount ?> of <?= $totalChecklist ?> essentials added</p>
                </div>
            </div>
            <?php if ($nextStep): ?>
                <a class="dash-next-step" href="<?= e($nextStep['href']) ?>">
                    <span>Next: <?= e($nextStep['label']) ?></span>
                    <span aria-hidden="true">→</span>
                </a>
            <?php else: ?>
                <div class="dash-next-step is-complete">
                    <span>All essentials complete</span>
                    <span aria-hidden="true">✓</span>
                </div>
            <?php endif; ?>
        </aside>
    </section>

    <section class="stats-grid dashboard-stats dash-stats" aria-label="Account summary">
        <article class="stat-card dash-stat-card">
            <div class="dash-stat-top">
                <span class="dash-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M5 20a7 7 0 0 1 14 0"></path></svg>
                </span>
            </div>
            <span>Profile status</span>
            <strong><?= e($profileStatusLabel) ?></strong>
            <a href="?page=profile">Edit your profile →</a>
        </article>
        <article class="stat-card dash-stat-card">
            <div class="dash-stat-top">
                <span class="dash-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                </span>
            </div>
            <span>Profile views</span>
            <strong><?= $profileViews ?></strong>
            <a href="<?= $recentViewers ? '#recent-viewers' : '?page=search' ?>"><?= $recentViewers ? 'See visitors →' : 'Discover members →' ?></a>
        </article>
        <article class="stat-card dash-stat-card<?= $pendingCount > 0 ? ' is-highlighted' : '' ?>">
            <div class="dash-stat-top">
                <span class="dash-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.5-9-9a5.2 5.2 0 0 1 9-4 5.2 5.2 0 0 1 9 4c-2 4.5-9 9-9 9Z"></path></svg>
                </span>
                <?php if ($pendingCount > 0): ?><span class="dash-stat-badge">New</span><?php endif; ?>
            </div>
            <span>Interests to review</span>
            <strong><?= $pendingCount ?></strong>
            <a href="?page=interests">View interests →</a>
        </article>
        <article class="stat-card dash-stat-card<?= $unreadCount > 0 ? ' is-highlighted' : '' ?>">
            <div class="dash-stat-top">
                <span class="dash-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"></path></svg>
                </span>
                <?php if ($unreadCount > 0): ?><span class="dash-stat-badge">Unread</span><?php endif; ?>
            </div>
            <span>Unread messages</span><strong><?= $unreadCount ?></strong>
            <a href="?page=messages">Open messages →</a>
        </article>
    </section>

    <section class="dash-quick-actions" aria-label="Quick actions">
        <a class="dash-action-card" href="?page=search">
            <span class="dash-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
            </span>
            <span class="dash-action-text"><strong>Discover</strong><small>Search profiles</small></span>
            <span class="dash-action-arrow" aria-hidden="true">→</span>
        </a>
        <a class="dash-action-card" href="?page=matches">
            <span class="dash-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l2.1 5.6L20 10.5l-4.5 3.6 1.5 5.9L12 16.8 7 20l1.5-5.9L4 10.5l5.9-1.9Z"></path></svg>
            </span>
            <span class="dash-action-text"><strong>Matches</strong><small><?= $hasPreferences ? 'By your preferences' : 'Compatible members' ?></small></span>
            <span class="dash-action-arrow" aria-hidden="true">→</span>
        </a>
        <a class="dash-action-card" href="?page=saved">
            <span class="dash-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4h12a1 1 0 0 1 1 1v16l-7-4-7 4V5a1 1 0 0 1 1-1Z"></path></svg>
            </span>
            <span class="dash-action-text"><strong>Saved</strong><small><?= $savedCount ?> shortlisted</small></span>
            <span class="dash-action-arrow" aria-hidden="true">→</span>
        </a>
        <a class="dash-action-card" href="?page=preferences">
            <span class="dash-action-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"></path><circle cx="9" cy="6" r="2" fill="white"></circle><circle cx="15" cy="12" r="2" fill="white"></circle><circle cx="10" cy="18" r="2" fill="white"></circle></svg>
            </span>
            <span class="dash-action-text"><strong>Preferences</strong><small><?= $hasPreferences ? 'Active match rules' : 'Set match rules' ?></small></span>
            <span class="dash-action-arrow" aria-hidden="true">→</span>
        </a>
        <?php if ($isModerator): ?>
            <a class="dash-action-card is-staff" href="?page=admin">
                <span class="dash-action-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3.5V12c0 4.8-3.4 8.3-8 9.5C7.4 20.3 4 16.8 4 12V6.5Z"></path><path d="m9 12 2 2 4-4"></path></svg>
                </span>
                <span class="dash-action-text"><strong>Moderation</strong><small>Reports &amp; profiles</small></span>
                <span class="dash-action-arrow" aria-hidden="true">→</span>
            </a>
        <?php endif; ?>
    </section>

    <section class="dash-main-grid">
        <div class="dash-panel">
            <div class="dash-panel-heading">
                <div>
                    <span class="eyebrow">Start exploring</span>
                    <h2><?= $hasPreferences ? 'Top matches for you' : 'Members to meet' ?></h2>
                </div>
                <a class="dash-panel-link" href="?page=matches">See all →</a>
            </div>
            <?php if ($suggestedProfiles): ?>
                <div class="dash-suggested-grid">
                    <?php foreach ($suggestedProfiles as $member): ?>
                        <a class="dash-mini-card" href="?page=view-profile&amp;id=<?= (int) $member['id'] ?>">
                            <div class="dash-mini-media">
                                <?php if ($member['photo_id']): ?>
                                    <img src="photo.php?id=<?= (int) $member['photo_id'] ?>" alt="Profile photo for <?= e($member['full_name']) ?>" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="dash-mini-initial"><?= e(mb_strtoupper(mb_substr($member['full_name'], 0, 1))) ?></span>
                                <?php endif; ?>
                                <?php if ($hasPreferences && $member['match']['score'] !== null): ?>
                                    <span class="dash-mini-score"><?= (int) $member['match']['score'] ?>% match</span>
                                <?php endif; ?>
                            </div>
                            <div class="dash-mini-body">
                                <strong><?= e($member['full_name']) ?></strong>
                                <span><?= (int) $member['age'] ?><?= ($loc = implode(', ', array_filter([$member['city'], $member['country']]))) ? ' · ' . e($loc) : '' ?></span>
                                <?php if (!empty($member['occupation'])): ?><small><?= e($member['occupation']) ?></small><?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dash-empty-box">
                    <span class="dash-empty-icon" aria-hidden="true">♡</span>
                    <p>Approved member profiles will appear here as soon as they join discovery.</p>
                    <a class="button button-small button-light" href="?page=search">Browse discovery</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="dash-panel">
            <div class="dash-panel-heading">
                <div>
                    <span class="eyebrow">At a glance</span>
                    <h2>Your connections &amp; tips</h2>
                </div>
            </div>
            <div class="dash-mini-stats">
                <a href="?page=messages">
                    <strong><?= $connectionCount ?></strong>
                    <span>Connections</span>
                </a>
                <a href="?page=saved">
                    <strong><?= $savedCount ?></strong>
                    <span>Saved</span>
                </a>
                <a href="?page=interests">
                    <strong><?= $sentPendingCount ?></strong>
                    <span>Sent pending</span>
                </a>
            </div>
            <?php if ($pendingChecklist): ?>
                <div class="dash-checklist-block">
                    <p class="dash-checklist-title">Simple steps to stand out</p>
                    <ul class="dash-checklist">
                        <?php foreach (array_slice($pendingChecklist, 0, 4) as $item): ?>
                            <li>
                                <a href="<?= e($item['href']) ?>">
                                    <span class="dash-check-dot" aria-hidden="true"></span>
                                    <span><?= e($item['label']) ?></span>
                                    <span class="dash-action-arrow" aria-hidden="true">→</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div class="dash-all-done">
                    <span class="dash-done-icon" aria-hidden="true">✓</span>
                    <div>
                        <strong>Your profile looks great!</strong>
                        <p>Every essential detail and preference is filled in.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dash-activity-grid">
        <div class="dash-panel" id="recent-viewers">
            <div class="dash-panel-heading">
                <div>
                    <span class="eyebrow">A little curiosity</span>
                    <h2>Recently viewed your profile</h2>
                </div>
                <?php if ($recentViewers): ?><span class="dash-count-pill"><?= count($recentViewers) ?></span><?php endif; ?>
            </div>
            <?php if ($recentViewers): ?>
                <div class="dash-visitor-list">
                    <?php foreach ($recentViewers as $viewer): ?>
                        <a class="dash-visitor-row" href="?page=view-profile&amp;id=<?= (int) $viewer['id'] ?>">
                            <span class="dash-row-avatar">
                                <?php if ($viewer['photo_id']): ?>
                                    <img src="photo.php?id=<?= (int) $viewer['photo_id'] ?>" alt="" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <?= e(mb_strtoupper(mb_substr($viewer['full_name'], 0, 1))) ?>
                                <?php endif; ?>
                            </span>
                            <span class="dash-row-info">
                                <strong><?= e($viewer['full_name']) ?></strong>
                                <small><?= e(implode(', ', array_filter([$viewer['city'], $viewer['country']]))) ?: 'Location not shared' ?></small>
                            </span>
                            <time datetime="<?= e($viewer['last_viewed_at']) ?>"><?= e($formatVisitDate($viewer['last_viewed_at'])) ?></time>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dash-empty-box">
                    <span class="dash-empty-icon" aria-hidden="true">◎</span>
                    <p>Profile views appear here when members visit your approved profile.</p>
                    <a class="button button-small button-light" href="?page=profile">Update profile</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="dash-panel">
            <div class="dash-panel-heading">
                <div>
                    <span class="eyebrow">Keep exploring</span>
                    <h2>Profiles you recently viewed</h2>
                </div>
                <?php if ($recentProfiles): ?><span class="dash-count-pill"><?= count($recentProfiles) ?></span><?php endif; ?>
            </div>
            <?php if ($recentProfiles): ?>
                <div class="dash-visitor-list">
                    <?php foreach ($recentProfiles as $recentProfile): ?>
                        <a class="dash-visitor-row" href="?page=view-profile&amp;id=<?= (int) $recentProfile['id'] ?>">
                            <span class="dash-row-avatar">
                                <?php if ($recentProfile['photo_id']): ?>
                                    <img src="photo.php?id=<?= (int) $recentProfile['photo_id'] ?>" alt="" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <?= e(mb_strtoupper(mb_substr($recentProfile['full_name'], 0, 1))) ?>
                                <?php endif; ?>
                            </span>
                            <span class="dash-row-info">
                                <strong><?= e($recentProfile['full_name']) ?></strong>
                                <small><?= e(implode(', ', array_filter([$recentProfile['city'], $recentProfile['country']]))) ?: 'Location not shared' ?></small>
                            </span>
                            <time datetime="<?= e($recentProfile['last_viewed_at']) ?>"><?= e($formatVisitDate($recentProfile['last_viewed_at'])) ?></time>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dash-empty-box">
                    <span class="dash-empty-icon" aria-hidden="true">⌕</span>
                    <p>Profiles you visit are collected here so you can easily find them again.</p>
                    <a class="button button-small button-light" href="?page=search">Browse profiles</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="dash-trust-strip" aria-label="Privacy and safety">
        <div class="dash-trust-copy">
            <span class="dash-trust-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3.5V12c0 4.8-3.4 8.3-8 9.5C7.4 20.3 4 16.8 4 12V6.5Z"></path></svg>
            </span>
            <p><strong>Privacy in your hands.</strong> Control who sees your profile, manage blocked accounts, or update your account settings anytime.</p>
        </div>
        <div class="dash-trust-links">
            <a href="?page=settings">Settings</a>
            <a href="?page=blocked">Blocked accounts</a>
            <a href="?page=safety">Safety tips</a>
        </div>
    </section>
</div>
