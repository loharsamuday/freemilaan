<?php
declare(strict_types=1);

function profile_detail_text(string $field, int $maximumLength): ?string
{
    $value = $_POST[$field] ?? '';
    if (!is_string($value)) {
        throw new DomainException('Enter valid profile details.');
    }

    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $maximumLength) {
        throw new DomainException('One or more profile details are too long.');
    }

    return $value === '' ? null : $value;
}

function profile_extended_details_from_post(): array
{
    $familyType = profile_detail_text('family_type', 30);
    $diet = profile_detail_text('diet', 30);
    $smoking = profile_detail_text('smoking', 30);
    $drinking = profile_detail_text('drinking', 30);
    $siblingsValue = $_POST['siblings_count'] ?? '';
    if (!is_string($siblingsValue)) {
        throw new DomainException('Enter a valid sibling count.');
    }

    $siblingsValue = trim($siblingsValue);
    $siblingsCount = null;
    if ($siblingsValue !== '') {
        $siblingsCount = filter_var($siblingsValue, FILTER_VALIDATE_INT);
        if ($siblingsCount === false || $siblingsCount < 0 || $siblingsCount > 20) {
            throw new DomainException('Sibling count must be between 0 and 20.');
        }
    }

    if ($familyType !== null && !in_array($familyType, ['nuclear', 'joint', 'extended', 'other'], true)) {
        throw new DomainException('Choose a valid family type.');
    }
    if ($diet !== null && !in_array($diet, ['vegetarian', 'non_vegetarian', 'vegan', 'other'], true)) {
        throw new DomainException('Choose a valid dietary preference.');
    }
    foreach (['smoking' => $smoking, 'drinking' => $drinking] as $field => $value) {
        if ($value !== null && !in_array($value, ['never', 'occasionally', 'regularly'], true)) {
            throw new DomainException('Choose valid lifestyle preferences.');
        }
    }

    return [
        'family_type' => $familyType,
        'family_values' => profile_detail_text('family_values', 120),
        'siblings_count' => $siblingsCount,
        'languages' => profile_detail_text('languages', 255),
        'diet' => $diet,
        'smoking' => $smoking,
        'drinking' => $drinking,
        'partner_expectations' => profile_detail_text('partner_expectations', 1500),
        'interests' => profile_detail_text('interests', 1000),
    ];
}

function load_visible_member_profile(PDO $pdo, int $viewerId, int $profileUserId): ?array
{
    if ($profileUserId < 1 || $profileUserId === $viewerId) {
        return null;
    }

    $statement = $pdo->prepare(
        "SELECT u.id, u.full_name, p.gender, p.birth_date, p.height_cm, p.marital_status,
                p.city, p.country, p.education, p.occupation, p.religion, p.community, p.about_me,
                p.family_type, p.family_values, p.siblings_count, p.languages, p.diet, p.smoking, p.drinking,
                p.partner_expectations, p.interests
         FROM users u
         JOIN profiles p ON p.user_id = u.id
         WHERE u.id = ? AND u.status = 'active'
           AND p.visibility = 'visible' AND p.moderation_status = 'approved'
           AND NOT EXISTS (
               SELECT 1 FROM blocked_users b
               WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
                  OR (b.blocker_id = u.id AND b.blocked_id = ?)
           )"
    );
    $statement->execute([$profileUserId, $viewerId, $viewerId]);
    return $statement->fetch() ?: null;
}
