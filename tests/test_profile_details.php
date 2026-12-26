<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/profile_details.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$_POST = [
    'family_type' => 'joint',
    'family_values' => '  Close-knit  ',
    'siblings_count' => '0',
    'languages' => 'English, Hindi',
    'diet' => 'vegetarian',
    'smoking' => 'never',
    'drinking' => 'occasionally',
    'partner_expectations' => 'Kindness and shared values',
    'interests' => 'Reading and hiking',
];
$details = profile_extended_details_from_post();
$assert($details['family_type'] === 'joint' && $details['family_values'] === 'Close-knit', 'Optional family details should be normalized.');
$assert($details['siblings_count'] === 0 && $details['languages'] === 'English, Hindi', 'Zero siblings and languages should be preserved.');
$assert($details['diet'] === 'vegetarian' && $details['drinking'] === 'occasionally', 'Valid lifestyle choices should be accepted.');
$assert($details['partner_expectations'] === 'Kindness and shared values' && $details['interests'] === 'Reading and hiking', 'Optional profile narratives should be preserved.');

$_POST = [];
$emptyDetails = profile_extended_details_from_post();
$assert($emptyDetails['siblings_count'] === null && $emptyDetails['family_type'] === null && $emptyDetails['interests'] === null, 'Empty optional profile details should remain unset.');

$invalidValues = [
    ['family_type' => 'not-a-family-type'],
    ['siblings_count' => '21'],
    ['diet' => 'not-a-diet'],
    ['smoking' => ['never']],
    ['languages' => str_repeat('a', 256)],
];
foreach ($invalidValues as $invalidFields) {
    $_POST = $invalidFields;
    $rejected = false;
    try {
        profile_extended_details_from_post();
    } catch (DomainException) {
        $rejected = true;
    }
    $assert($rejected, 'Invalid or oversized profile details must be rejected.');
}

echo "Profile detail validation tests passed.\n";
