<?php
declare(strict_types=1);

function matching_optional_integer(string $key, int $minimum, int $maximum): ?int
{
    $raw = $_POST[$key] ?? '';
    if (!is_string($raw)) {
        throw new DomainException('Enter valid partner preferences.');
    }
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    $value = filter_var($raw, FILTER_VALIDATE_INT);
    if ($value === false || $value < $minimum || $value > $maximum) {
        throw new DomainException('One of the age or height preferences is outside the allowed range.');
    }
    return $value;
}

function matching_preference_text(string $key, int $maximum): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new DomainException('Enter valid partner preferences.');
    }
    return mb_substr(trim($value), 0, $maximum);
}

function matching_preferences_from_post(): array
{
    $gender = $_POST['gender'] ?? '';
    $maritalStatus = $_POST['marital_status'] ?? '';
    if (!is_string($gender) || !in_array($gender, ['any', 'woman', 'man', 'nonbinary'], true)
        || !is_string($maritalStatus) || !in_array($maritalStatus, ['any', 'never_married', 'divorced', 'widowed', 'annulled'], true)) {
        throw new DomainException('Choose valid gender and marital-status preferences.');
    }

    $preferences = [
        'gender' => $gender,
        'min_age' => matching_optional_integer('min_age', 18, 100),
        'max_age' => matching_optional_integer('max_age', 18, 100),
        'min_height_cm' => matching_optional_integer('min_height_cm', 120, 230),
        'max_height_cm' => matching_optional_integer('max_height_cm', 120, 230),
        'country' => matching_preference_text('country', 100),
        'education' => matching_preference_text('education', 120),
        'occupation' => matching_preference_text('occupation', 120),
        'marital_status' => $maritalStatus,
        'religion' => matching_preference_text('religion', 100),
        'community' => matching_preference_text('community', 100),
    ];

    if (($preferences['min_age'] !== null && $preferences['max_age'] !== null
            && $preferences['min_age'] > $preferences['max_age'])
        || ($preferences['min_height_cm'] !== null && $preferences['max_height_cm'] !== null
            && $preferences['min_height_cm'] > $preferences['max_height_cm'])) {
        throw new DomainException('Minimum age and height must not exceed their maximum values.');
    }
    return $preferences;
}

function profile_matching_preferences_active(array $preferences): bool
{
    foreach (['min_age', 'max_age', 'min_height_cm', 'max_height_cm', 'country', 'education', 'occupation', 'religion', 'community'] as $key) {
        if (isset($preferences[$key]) && trim((string) $preferences[$key]) !== '') {
            return true;
        }
    }
    return ($preferences['gender'] ?? 'any') !== 'any'
        || ($preferences['marital_status'] ?? 'any') !== 'any';
}

function matching_text_equals(?string $candidate, ?string $preferred): bool
{
    if ($candidate === null || trim($candidate) === '' || $preferred === null || trim($preferred) === '') {
        return false;
    }
    return mb_strtolower(trim($candidate), 'UTF-8') === mb_strtolower(trim($preferred), 'UTF-8');
}

function calculate_profile_match(array $candidate, array $preferences): array
{
    $criteria = [];
    $minAge = $preferences['min_age'] ?? null;
    $maxAge = $preferences['max_age'] ?? null;
    if ($minAge !== null || $maxAge !== null) {
        $age = (int) ($candidate['age'] ?? 0);
        $criteria[] = [
            'label' => 'Age',
            'weight' => 25,
            'matched' => ($minAge === null || $age >= (int) $minAge)
                && ($maxAge === null || $age <= (int) $maxAge),
        ];
    }

    $minHeight = $preferences['min_height_cm'] ?? null;
    $maxHeight = $preferences['max_height_cm'] ?? null;
    if ($minHeight !== null || $maxHeight !== null) {
        $height = isset($candidate['height_cm']) ? (int) $candidate['height_cm'] : null;
        $criteria[] = [
            'label' => 'Height',
            'weight' => 15,
            'matched' => $height !== null
                && ($minHeight === null || $height >= (int) $minHeight)
                && ($maxHeight === null || $height <= (int) $maxHeight),
        ];
    }

    if (($preferences['gender'] ?? 'any') !== 'any') {
        $criteria[] = [
            'label' => 'Gender preference',
            'weight' => 20,
            'matched' => ($candidate['gender'] ?? '') === $preferences['gender'],
        ];
    }

    foreach ([
        'country' => ['label' => 'Location', 'weight' => 10],
        'education' => ['label' => 'Education', 'weight' => 10],
        'occupation' => ['label' => 'Occupation', 'weight' => 5],
        'religion' => ['label' => 'Religion preference', 'weight' => 3],
        'community' => ['label' => 'Community preference', 'weight' => 2],
    ] as $key => $definition) {
        $preferred = $preferences[$key] ?? null;
        if (is_string($preferred) && trim($preferred) !== '') {
            $criteria[] = [
                'label' => $definition['label'],
                'weight' => $definition['weight'],
                'matched' => matching_text_equals(
                    isset($candidate[$key]) ? (string) $candidate[$key] : null,
                    $preferred
                ),
            ];
        }
    }

    if (($preferences['marital_status'] ?? 'any') !== 'any') {
        $criteria[] = [
            'label' => 'Marital status',
            'weight' => 10,
            'matched' => ($candidate['marital_status'] ?? '') === $preferences['marital_status'],
        ];
    }

    $totalWeight = array_sum(array_column($criteria, 'weight'));
    $matchedWeight = 0;
    foreach ($criteria as $criterion) {
        if ($criterion['matched']) {
            $matchedWeight += $criterion['weight'];
        }
    }

    return [
        'score' => $totalWeight > 0 ? (int) round($matchedWeight * 100 / $totalWeight) : null,
        'reasons' => $criteria,
    ];
}
