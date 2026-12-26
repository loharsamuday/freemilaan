<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/search.php';

$valid = profile_search_filters_from_query([
    'q' => '  Toronto  ',
    'gender' => 'woman',
    'min_age' => '25',
    'max_age' => '40',
    'min_height_cm' => '150',
    'max_height_cm' => '190',
    'city' => 'Toronto',
    'country' => 'Canada',
    'education' => 'University',
    'occupation' => 'Engineer',
    'marital_status' => 'never_married',
    'result_page' => '2',
]);
if ($valid['errors'] || $valid['filters']['q'] !== 'Toronto'
    || $valid['filters']['min_age'] !== 25 || $valid['filters']['max_height_cm'] !== 190
    || $valid['filters']['marital_status'] !== 'never_married' || $valid['result_page'] !== 2) {
    throw new RuntimeException('Valid search filters should be normalized and retained.');
}

$invalidRange = profile_search_filters_from_query([
    'min_age' => '41',
    'max_age' => '30',
    'min_height_cm' => '200',
    'max_height_cm' => '180',
]);
if (!$invalidRange['errors']) {
    throw new RuntimeException('Reversed age and height ranges should be rejected.');
}

$invalidValues = profile_search_filters_from_query([
    'q' => ['not', 'text'],
    'gender' => 'unknown',
    'min_age' => '17',
    'result_page' => '999999999',
]);
if (count($invalidValues['errors']) < 4 || $invalidValues['values']['q'] !== '') {
    throw new RuntimeException('Malformed search values should produce visible validation errors.');
}

echo "Search filter tests passed.\n";
