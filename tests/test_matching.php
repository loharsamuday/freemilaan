<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/matching.php';

$preferences = [
    'gender' => 'man',
    'min_age' => 28,
    'max_age' => 40,
    'min_height_cm' => 165,
    'max_height_cm' => 190,
    'country' => 'India',
    'education' => 'University',
    'occupation' => 'Engineer',
    'marital_status' => 'never_married',
    'religion' => 'Optional',
    'community' => 'Optional',
];
$candidate = [
    'gender' => 'man',
    'age' => 35,
    'height_cm' => 175,
    'country' => 'india',
    'education' => 'University',
    'occupation' => 'Engineer',
    'marital_status' => 'never_married',
    'religion' => 'Different',
    'community' => 'Different',
];
$match = calculate_profile_match($candidate, $preferences);
if ($match['score'] !== 95 || count($match['reasons']) !== 9) {
    throw new RuntimeException('Match scoring should explain all configured criteria and treat religion/community as soft indicators.');
}

$candidate['age'] = 50;
$outsideAge = calculate_profile_match($candidate, $preferences);
if ($outsideAge['score'] !== 70) {
    throw new RuntimeException('An age preference mismatch should reduce the score without hiding the profile.');
}

$noPreferences = calculate_profile_match($candidate, [
    'gender' => 'any',
    'marital_status' => 'any',
]);
if ($noPreferences['score'] !== null || $noPreferences['reasons'] !== []) {
    throw new RuntimeException('No selected preferences should produce no compatibility score.');
}

$_POST = [
    'gender' => 'woman',
    'marital_status' => 'any',
    'min_age' => '25',
    'max_age' => '45',
    'min_height_cm' => '',
    'max_height_cm' => '',
    'country' => '  Canada  ',
    'education' => '',
    'occupation' => '',
    'religion' => '',
    'community' => '',
];
$normalized = matching_preferences_from_post();
if ($normalized['min_age'] !== 25 || $normalized['country'] !== 'Canada') {
    throw new RuntimeException('Preference form values should be validated and normalized.');
}

$_POST['min_age'] = '46';
$invalidRangeRejected = false;
try {
    matching_preferences_from_post();
} catch (DomainException) {
    $invalidRangeRejected = true;
}
if (!$invalidRangeRejected) {
    throw new RuntimeException('Invalid minimum/maximum preference ranges must be rejected.');
}

echo "Matching score tests passed.\n";
