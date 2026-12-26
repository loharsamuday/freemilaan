<?php
declare(strict_types=1);

function profile_search_filters_from_query(array $query): array
{
    $errors = [];
    $values = [];
    $filters = [];

    $readText = static function (string $key, int $maximumLength) use ($query, &$values, &$errors): string {
        $raw = $query[$key] ?? '';
        if (!is_string($raw)) {
            $errors[] = 'Search values must be text.';
            $values[$key] = '';
            return '';
        }

        $value = trim($raw);
        if (mb_strlen($value, 'UTF-8') > $maximumLength) {
            $errors[] = 'One or more search text fields are too long.';
            $value = mb_substr($value, 0, $maximumLength, 'UTF-8');
        }
        $values[$key] = $value;
        return $value;
    };

    $readInteger = static function (string $key, int $minimum, int $maximum) use ($query, &$values, &$errors): ?int {
        $raw = $query[$key] ?? '';
        if (!is_string($raw)) {
            $errors[] = 'Numeric search filters must be valid whole numbers.';
            $values[$key] = '';
            return null;
        }

        $raw = trim($raw);
        $values[$key] = $raw;
        if ($raw === '') {
            return null;
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            $errors[] = 'Age filters must be between 18 and 100; height filters must be between 120 and 230 centimetres.';
            return null;
        }
        return $value;
    };

    $filters['q'] = $readText('q', 100);
    $filters['city'] = $readText('city', 100);
    $filters['country'] = $readText('country', 100);
    $filters['education'] = $readText('education', 120);
    $filters['occupation'] = $readText('occupation', 120);

    $filters['gender'] = $readText('gender', 20);
    if (!in_array($filters['gender'], ['', 'woman', 'man', 'nonbinary'], true)) {
        $errors[] = 'Choose a valid gender filter.';
        $filters['gender'] = '';
        $values['gender'] = '';
    }

    $filters['marital_status'] = $readText('marital_status', 20);
    if (!in_array($filters['marital_status'], ['', 'never_married', 'divorced', 'widowed', 'annulled'], true)) {
        $errors[] = 'Choose a valid marital-status filter.';
        $filters['marital_status'] = '';
        $values['marital_status'] = '';
    }

    $filters['min_age'] = $readInteger('min_age', 18, 100);
    $filters['max_age'] = $readInteger('max_age', 18, 100);
    $filters['min_height_cm'] = $readInteger('min_height_cm', 120, 230);
    $filters['max_height_cm'] = $readInteger('max_height_cm', 120, 230);
    if (($filters['min_age'] !== null && $filters['max_age'] !== null && $filters['min_age'] > $filters['max_age'])
        || ($filters['min_height_cm'] !== null && $filters['max_height_cm'] !== null && $filters['min_height_cm'] > $filters['max_height_cm'])) {
        $errors[] = 'Minimum age and height must not exceed their corresponding maximum values.';
    }

    $rawPage = $query['result_page'] ?? '1';
    $requestedPage = is_string($rawPage) ? filter_var(trim($rawPage), FILTER_VALIDATE_INT) : false;
    if ($requestedPage === false || $requestedPage < 1 || $requestedPage > 1000000) {
        $errors[] = 'The requested result page is invalid.';
        $requestedPage = 1;
    }

    return [
        'filters' => $filters,
        'values' => $values,
        'result_page' => $requestedPage,
        'errors' => array_values(array_unique($errors)),
    ];
}
