<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'freemilan_wf_' . bin2hex(random_bytes(6));
$sessDir = $workDir . DIRECTORY_SEPARATOR . 'sessions';
$photoDir = $workDir . DIRECTORY_SEPARATOR . 'photos';
$uploadTmpDir = $workDir . DIRECTORY_SEPARATOR . 'upload_tmp';
$errLog = $workDir . DIRECTORY_SEPARATOR . 'php_errors.log';
$docRoot = dirname(__DIR__);

if (!mkdir($sessDir, 0777, true) || !mkdir($photoDir, 0777, true) || !mkdir($uploadTmpDir, 0777, true)) {
    throw new RuntimeException('Could not create temporary test directories.');
}

$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$sock) {
    throw new RuntimeException("Could not allocate test port: $errstr");
}
$addr = stream_socket_get_name($sock, false);
fclose($sock);

$cmd = [
    PHP_BINARY,
    '-d', 'output_buffering=0',
    '-d', 'session.save_path=' . $sessDir,
    '-d', 'upload_tmp_dir=' . $uploadTmpDir,
    '-d', 'error_log=' . $errLog,
    '-d', 'log_errors=1',
    '-d', 'display_errors=0',
    '-S', $addr,
    '-t', $docRoot,
];
$env = getenv();
$env['FREEMILAN_PROFILE_PHOTO_DIR'] = $photoDir;
$env['APP_BASE_URL'] = 'http://' . $addr;
$env['PASSWORD_RESET_DEV_TOKEN_DISPLAY'] = 'true';

$pipes = [];
$proc = proc_open(
    $cmd,
    [
        0 => ['pipe', 'r'],
        1 => ['file', $workDir . DIRECTORY_SEPARATOR . 'stdout.log', 'w'],
        2 => ['file', $workDir . DIRECTORY_SEPARATOR . 'stderr.log', 'w'],
    ],
    $pipes,
    $docRoot,
    $env
);
if (!is_resource($proc)) {
    throw new RuntimeException('Could not start PHP test server.');
}
fclose($pipes[0]);

$pdo = db_connection();

$prefix = 'wf-test-' . bin2hex(random_bytes(5));
$userIds = [];
$auditPrefix = $prefix . '-note';
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$http = static function (string $path, ?array $post = null, array &$cookies = [], ?array $multipart = null) use ($addr): array {
    $fp = stream_socket_client('tcp://' . $addr, $errno, $errstr, 5);
    if (!$fp) {
        throw new RuntimeException("HTTP connect failed: $errno $errstr");
    }
    $method = ($post !== null || $multipart !== null) ? 'POST' : 'GET';
    $bodyStr = '';
    $contentType = '';
    if ($multipart !== null) {
        $boundary = '----FreeMilanBoundary' . bin2hex(random_bytes(8));
        $contentType = 'multipart/form-data; boundary=' . $boundary;
        foreach ($multipart['fields'] ?? [] as $name => $value) {
            $bodyStr .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($multipart['files'] ?? [] as $file) {
            $bodyStr .= "--$boundary\r\nContent-Disposition: form-data; name=\"{$file['field']}\"; filename=\"{$file['name']}\"\r\nContent-Type: {$file['mime']}\r\n\r\n{$file['content']}\r\n";
        }
        $bodyStr .= "--$boundary--\r\n";
    } elseif ($post !== null) {
        $contentType = 'application/x-www-form-urlencoded';
        $bodyStr = http_build_query($post);
    }

    $req = "$method $path HTTP/1.1\r\nHost: $addr\r\nConnection: close\r\n";
    if ($cookies) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "$k=$v";
        }
        $req .= 'Cookie: ' . implode('; ', $pairs) . "\r\n";
    }
    if ($method === 'POST') {
        $req .= "Content-Type: $contentType\r\nContent-Length: " . strlen($bodyStr) . "\r\n";
    }
    $req .= "\r\n" . $bodyStr;
    fwrite($fp, $req);
    $raw = stream_get_contents($fp);
    fclose($fp);

    [$rawHeaders, $body] = explode("\r\n\r\n", $raw, 2) + ['', ''];
    $headerLines = explode("\r\n", $rawHeaders);
    preg_match('#HTTP/\S+\s+(\d+)#', $headerLines[0] ?? '', $sm);
    $code = (int) ($sm[1] ?? 0);
    $location = '';
    $headersMap = [];
    foreach ($headerLines as $hl) {
        if (strpos($hl, ':') !== false) {
            [$hk, $hv] = explode(':', $hl, 2);
            $headersMap[strtolower(trim($hk))] = trim($hv);
        }
        if (stripos($hl, 'Set-Cookie:') === 0) {
            $val = trim(substr($hl, 11));
            $kv = explode(';', $val, 2)[0];
            if (strpos($kv, '=') !== false) {
                [$ck, $cv] = explode('=', $kv, 2);
                if ($cv === '' || stripos($val, 'Max-Age=0') !== false || stripos($val, 'expires=Thu, 01-Jan-1970') !== false) {
                    unset($cookies[trim($ck)]);
                } else {
                    $cookies[trim($ck)] = trim($cv);
                }
            }
        } elseif (stripos($hl, 'Location:') === 0) {
            $location = trim(substr($hl, 9));
        }
    }
    return ['code' => $code, 'headers' => $headersMap, 'body' => $body, 'location' => $location];
};

$extractCsrf = static function (string $html): string {
    if (!preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m)) {
        throw new RuntimeException('CSRF token not found in response HTML.');
    }
    return html_entity_decode($m[1], ENT_QUOTES);
};

$makeImageBytes = static function (string $format, int $width = 24, int $height = 24): string {
    $im = imagecreatetruecolor($width, $height);
    if ($width > 100 && $height > 100) {
        for ($y = 0; $y < $height; $y += 8) {
            $c = imagecolorallocate($im, (int) (($y * 255) / $height), 120, (int) (200 - ($y * 150) / $height));
            imagefilledrectangle($im, 0, $y, $width, $y + 8, $c);
        }
    }
    ob_start();
    if ($format === 'png') {
        imagepng($im);
    } elseif ($format === 'jpg') {
        imagejpeg($im, null, 92);
    } elseif ($format === 'webp') {
        imagewebp($im, null, 85);
    } elseif ($format === 'avif' && function_exists('imageavif')) {
        imageavif($im, null, 60, 8);
    }
    $bytes = (string) ob_get_clean();
    imagedestroy($im);
    return $bytes;
};

try {
    for ($i = 0; $i < 40; $i++) {
        $fp = @fsockopen('127.0.0.1', (int) explode(':', $addr)[1], $e1, $e2, 0.2);
        if ($fp) {
            fclose($fp);
            break;
        }
        usleep(100000);
    }

    $emptyCookies = [];
    foreach (['home', 'about', 'how-it-works', 'safety', 'faq', 'contact', 'privacy', 'terms', 'login', 'register', 'forgot-password'] as $pub) {
        $r = $http('/?page=' . $pub, null, $emptyCookies);
        $assert($r['code'] === 200, "Public page '$pub' should return 200 (got {$r['code']}).");
    }
    $r404 = $http('/?page=nonexistent-page', null, $emptyCookies);
    $assert($r404['code'] === 404, 'Unknown page should return HTTP 404.');

    $rPhotoUnauth = $http('/photo.php?id=1', null, $emptyCookies);
    $assert($rPhotoUnauth['code'] === 302 && $rPhotoUnauth['location'] === './?page=login', 'Unauthenticated photo.php should redirect to ./?page=login.');

    // CSRF rejection
    $cReg = [];
    $regGet = $http('/?page=register', null, $cReg);
    $csrfReg = $extractCsrf($regGet['body']);
    $badCsrf = $http('/?page=register', ['csrf_token' => 'invalid', 'action' => 'register'], $cReg);
    $assert($badCsrf['code'] === 419, 'Invalid CSRF token should return HTTP 419.');

    // Registration page should default country_code to +91
    $assert(preg_match('/<select[^>]*name=["\']country_code["\'].*?<option[^>]*value=["\']\+91["\'][^>]*selected/s', $regGet['body']) === 1, 'Register form should default country_code to +91.');

    // Registration validation: invalid country code, <10, >10, non-digit mobile, under 18 & >120 years rejected
    foreach ([
        ['country_code' => '+9999', 'mobile_number' => '9876543210', 'msg' => 'Invalid country code should redirect back.'],
        ['country_code' => '+91', 'mobile_number' => '987654321', 'msg' => '9-digit mobile number should redirect back.'],
        ['country_code' => '+91', 'mobile_number' => '98765432101', 'msg' => '11-digit mobile number should redirect back.'],
        ['country_code' => '+91', 'mobile_number' => '98765abcde', 'msg' => 'Non-digit mobile number should redirect back.'],
        ['country_code' => '+91', 'mobile_number' => '+919876543210', 'msg' => 'Country code inside mobile_number field should redirect back.'],
    ] as $case) {
        $rBadMobile = $http('/?page=register', [
            'csrf_token' => $csrfReg, 'action' => 'register',
            'full_name' => 'Bad Mobile', 'email' => $prefix . '-badmob@example.test',
            'country_code' => $case['country_code'],
            'mobile_number' => $case['mobile_number'],
            'gender' => 'woman', 'birth_date' => '1994-05-15',
            'password' => 'valid-pass-123', 'password_confirm' => 'valid-pass-123', 'terms' => '1',
        ], $cReg);
        $assert($rBadMobile['code'] === 302 && $rBadMobile['location'] === '?page=register', $case['msg']);
    }
    $rUnder18 = $http('/?page=register', [
        'csrf_token' => $csrfReg, 'action' => 'register',
        'full_name' => 'Young User', 'email' => $prefix . '-young@example.test',
        'country_code' => '+91',
        'mobile_number' => '9876543210',
        'gender' => 'woman', 'birth_date' => date('Y-m-d', strtotime('-17 years')),
        'password' => 'valid-pass-123', 'password_confirm' => 'valid-pass-123', 'terms' => '1',
    ], $cReg);
    $assert($rUnder18['code'] === 302 && $rUnder18['location'] === '?page=register', 'Under-18 registration should redirect back.');
    $rAncient = $http('/?page=register', [
        'csrf_token' => $csrfReg, 'action' => 'register',
        'full_name' => 'Old User', 'email' => $prefix . '-old@example.test',
        'country_code' => '+91',
        'mobile_number' => '9876543210',
        'gender' => 'woman', 'birth_date' => '0001-01-01',
        'password' => 'valid-pass-123', 'password_confirm' => 'valid-pass-123', 'terms' => '1',
    ], $cReg);
    $assert($rAncient['code'] === 302 && $rAncient['location'] === '?page=register', 'Implausible >120yr birth date should be rejected.');

    // Valid registration
    $aliceEmail = $prefix . '-alice@example.test';
    $rAliceReg = $http('/?page=register', [
        'csrf_token' => $csrfReg, 'action' => 'register',
        'full_name' => 'Alice Workflow', 'email' => $aliceEmail,
        'country_code' => '+91',
        'mobile_number' => '9876543210',
        'gender' => 'woman', 'birth_date' => '1994-05-15',
        'password' => 'alice-secret-123', 'password_confirm' => 'alice-secret-123', 'terms' => '1',
    ], $cReg);
    $assert($rAliceReg['code'] === 302 && $rAliceReg['location'] === '?page=dashboard', 'Valid registration should redirect to dashboard.');
    $aliceId = (int) $pdo->query("SELECT id FROM users WHERE email = " . $pdo->quote($aliceEmail))->fetchColumn();
    $assert($aliceId > 0, 'Registered user must exist in DB.');
    $aliceMobile = (string) $pdo->query("SELECT mobile_number FROM users WHERE id = $aliceId")->fetchColumn();
    $assert($aliceMobile === '+919876543210', 'Registered mobile number should combine country_code and 10-digit number.');
    $userIds[] = $aliceId;

    // Create Bob (approved), Carol (pending), Admin, Moderator
    $createUser = static function (string $suffix, string $role = 'user', string $status = 'active', string $profileMod = 'approved', string $city = 'Delhi') use ($pdo, $prefix, &$userIds): int {
        $email = $prefix . '-' . $suffix . '@example.test';
        $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)')
            ->execute(['User ' . $suffix, $email, password_hash('member-secret-123', PASSWORD_DEFAULT), $role, $status]);
        $id = (int) $pdo->lastInsertId();
        $userIds[] = $id;
        $pdo->prepare("INSERT INTO profiles (user_id, gender, birth_date, height_cm, marital_status, city, country, education, occupation, moderation_status) VALUES (?, 'man', '1992-03-10', 178, 'never_married', ?, 'India', 'University', 'Engineer', ?)")
            ->execute([$id, $city, $profileMod]);
        return $id;
    };
    $bobId = $createUser('bob');
    $carolId = $createUser('carol', 'user', 'active', 'pending');
    $modId = $createUser('mod', 'moderator', 'active', 'pending');
    $adminId = $createUser('admin', 'admin', 'active', 'pending');

    $loginAs = static function (string $email, string $password) use ($http, $extractCsrf): array {
        $c = [];
        $lp = $http('/?page=login', null, $c);
        $csrf = $extractCsrf($lp['body']);
        $res = $http('/?page=login', ['csrf_token' => $csrf, 'action' => 'login', 'email' => $email, 'password' => $password], $c);
        return ['cookies' => $c, 'res' => $res];
    };

    // Alice profile edit & invalid extended detail check
    $aliceDash = $http('/?page=profile', null, $cReg);
    $csrfAlice = $extractCsrf($aliceDash['body']);
    $http('/?page=profile', [
        'csrf_token' => $csrfAlice, 'action' => 'save_profile',
        'city' => 'Mumbai', 'country' => 'India', 'height_cm' => '165', 'marital_status' => 'never_married',
        'education' => 'University', 'occupation' => 'Designer', 'family_type' => 'nuclear',
        'siblings_count' => '1', 'languages' => 'English, Hindi', 'diet' => 'vegetarian',
        'visibility' => 'visible', 'about_me' => 'Hello world',
    ], $cReg);
    $aliceCity = $pdo->query("SELECT city FROM profiles WHERE user_id = $aliceId")->fetchColumn();
    $assert($aliceCity === 'Mumbai', 'Valid profile save should persist city.');
    $http('/?page=profile', [
        'csrf_token' => $csrfAlice, 'action' => 'save_profile',
        'city' => 'ChangedCity', 'siblings_count' => '99', 'visibility' => 'visible',
    ], $cReg);
    $aliceCityAfterErr = $pdo->query("SELECT city FROM profiles WHERE user_id = $aliceId")->fetchColumn();
    $assert($aliceCityAfterErr === 'Mumbai', 'Invalid profile submission must not overwrite saved fields.');

    // Photo uploads (PNG, JPEG, WebP + large JPEG resize/compress + invalid fake PNG)
    $preferredOutput = strtolower(trim((string) PROFILE_PHOTO_OUTPUT_FORMAT));
    $expectedExt = match ($preferredOutput) {
        'webp' => 'webp',
        'avif' => 'avif',
        default => function_exists('imageavif') ? 'avif' : 'webp',
    };
    $expectedMime = 'image/' . $expectedExt;
    $largeJpgBytes = $makeImageBytes('jpg', 1800, 1200);
    $rPng = $http('/?page=profile', null, $cReg, [
        'fields' => ['csrf_token' => $csrfAlice, 'action' => 'upload_photos'],
        'files' => [
            ['field' => 'photos[]', 'name' => 'p1.png', 'mime' => 'image/png', 'content' => $makeImageBytes('png')],
            ['field' => 'photos[]', 'name' => 'p2.jpg', 'mime' => 'image/jpeg', 'content' => $largeJpgBytes],
            ['field' => 'photos[]', 'name' => 'p3.webp', 'mime' => 'image/webp', 'content' => $makeImageBytes('webp')],
        ],
    ]);
    $assert($rPng['code'] === 302 && $rPng['location'] === '?page=profile', 'Valid PNG/JPEG/WebP upload should succeed.');
    $alicePhotos = $pdo->query("SELECT id, file_name, mime_type, file_size, is_primary, moderation_status FROM profile_photos WHERE user_id = $aliceId ORDER BY id")->fetchAll();
    $assert(count($alicePhotos) === 3, 'All 3 valid image formats should be saved.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($alicePhotos as $ap) {
        $assert($ap['mime_type'] === $expectedMime, "Uploaded photo should be stored as $expectedMime (got {$ap['mime_type']}).");
        $assert(str_ends_with($ap['file_name'], '.' . $expectedExt), "Stored file should have .$expectedExt extension.");
        $diskPath = $photoDir . DIRECTORY_SEPARATOR . $ap['file_name'];
        $assert(is_file($diskPath), 'Compressed photo file must exist on disk.');
        $assert((int) $ap['file_size'] === filesize($diskPath), 'Stored file_size must match compressed disk file size.');
        $assert($finfo->file($diskPath) === $expectedMime, "Disk file content must detect as $expectedMime.");
    }
    $largePhotoPath = $photoDir . DIRECTORY_SEPARATOR . $alicePhotos[1]['file_name'];
    $largeDims = getimagesize($largePhotoPath);
    $assert($largeDims !== false && $largeDims[0] === 1200 && $largeDims[1] === 800, 'Large 1800x1200 upload should be resized to 1200x800.');
    $assert((int) $alicePhotos[1]['file_size'] < strlen($largeJpgBytes), 'Compressed large photo must be smaller than original JPEG.');

    // Corrupt image rejected
    $http('/?page=profile', null, $cReg, [
        'fields' => ['csrf_token' => $csrfAlice, 'action' => 'upload_photos'],
        'files' => [
            ['field' => 'photos[]', 'name' => 'bad.png', 'mime' => 'image/png', 'content' => 'not-an-image-payload'],
        ],
    ]);
    $photoCountAfterBad = (int) $pdo->query("SELECT COUNT(*) FROM profile_photos WHERE user_id = $aliceId")->fetchColumn();
    $assert($photoCountAfterBad === 3, 'Invalid image payload must be rejected.');

    // Owner sees pending photo; Bob gets 404 on pending photo; Moderator sees pending photo
    $photo1Id = (int) $alicePhotos[0]['id'];
    $photo2Id = (int) $alicePhotos[1]['id'];
    $photo3Id = (int) $alicePhotos[2]['id'];
    $rOwnerPhoto = $http('/photo.php?id=' . $photo1Id, null, $cReg);
    $assert($rOwnerPhoto['code'] === 200 && ($rOwnerPhoto['headers']['content-type'] ?? '') === $expectedMime, "Owner should retrieve own pending photo as $expectedMime.");
    $assert(strpos($rOwnerPhoto['headers']['content-disposition'] ?? '', 'profile-photo.' . $expectedExt) !== false, "Content-Disposition filename should use .$expectedExt.");

    $bobAuth = $loginAs($prefix . '-bob@example.test', 'member-secret-123');
    $cBob = $bobAuth['cookies'];
    $rBobPendingPhoto = $http('/photo.php?id=' . $photo1Id, null, $cBob);
    $assert($rBobPendingPhoto['code'] === 404, 'Other member must get 404 on pending photo.');

    $modAuth = $loginAs($prefix . '-mod@example.test', 'member-secret-123');
    $cMod = $modAuth['cookies'];
    $assert($modAuth['res']['location'] === '?page=admin', 'Moderator sign-in should redirect to ?page=admin.');
    $rModPendingPhoto = $http('/photo.php?id=' . $photo1Id, null, $cMod);
    $assert($rModPendingPhoto['code'] === 200, 'Moderator should retrieve pending photo for review.');

    // Moderator approves Alice's profile & photo2 first (while photo1 is pending is_primary=1) -> only 1 primary; rejects photo3; approves photo1
    $modAdminPage = $http('/?page=admin', null, $cMod);
    $csrfMod = $extractCsrf($modAdminPage['body']);
    $aliceProfileId = (int) $pdo->query("SELECT id FROM profiles WHERE user_id = $aliceId")->fetchColumn();
    $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_moderate_profile', 'profile_id' => $aliceProfileId, 'moderation_status' => 'approved', 'moderation_note' => $auditPrefix . '-prof'], $cMod);
    $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_moderate_photo', 'photo_id' => $photo2Id, 'moderation_status' => 'approved', 'moderation_note' => $auditPrefix . '-ph2'], $cMod);
    $primCount = (int) $pdo->query("SELECT COUNT(*) FROM profile_photos WHERE user_id = $aliceId AND is_primary = 1")->fetchColumn();
    $assert($primCount === 1, 'Approving 2nd photo while 1st is pending primary must keep exactly 1 primary photo.');
    $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_moderate_photo', 'photo_id' => $photo3Id, 'moderation_status' => 'rejected', 'moderation_note' => $auditPrefix . '-ph3'], $cMod);
    $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_moderate_photo', 'photo_id' => $photo1Id, 'moderation_status' => 'approved', 'moderation_note' => $auditPrefix . '-ph1'], $cMod);

    // Delete primary photo (photo2) -> approved photo1 must become primary, NOT rejected photo3!
    $http('/?page=profile', ['csrf_token' => $csrfAlice, 'action' => 'delete_photo', 'photo_id' => $photo2Id], $cReg);
    $primAfterDelete = (int) $pdo->query("SELECT id FROM profile_photos WHERE user_id = $aliceId AND is_primary = 1")->fetchColumn();
    $assert($primAfterDelete === $photo1Id, 'Deleting primary photo should promote approved photo over rejected photo.');

    // Moderator blocked from admin-only actions (403)
    $rModUser = $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_update_user', 'user_id' => $bobId, 'status' => 'suspended', 'moderation_note' => $auditPrefix . '-forbid'], $cMod);
    $assert($rModUser['code'] === 403, 'Moderator must get 403 on admin_update_user.');
    $rModRole = $http('/?page=admin', ['csrf_token' => $csrfMod, 'action' => 'admin_update_role', 'user_id' => $bobId, 'role' => 'moderator', 'moderation_note' => $auditPrefix . '-forbid'], $cMod);
    $assert($rModRole['code'] === 403, 'Moderator must get 403 on admin_update_role.');
    $assert(strpos($modAdminPage['body'], '+919876543210') === false, 'Moderator page must not expose member mobile numbers.');

    // Member blocked from ?page=admin (403)
    $rBobAdmin = $http('/?page=admin', null, $cBob);
    $assert($rBobAdmin['code'] === 403, 'Regular member must get 403 on ?page=admin.');

    // Search form & view-profile 404/200 & saved-from-matches
    $bobSearch = $http('/?page=search', null, $cBob);
    $assert(preg_match('/<form[^>]*search-filter-form[^>]*>.*?name=["\']page["\'][^>]*value=["\']search["\']/s', $bobSearch['body']) === 1, 'Search filter form must include hidden page=search.');
    $bobSearchFiltered = $http('/?page=search&city=Mumbai&gender=woman', null, $cBob);
    $assert(strpos($bobSearchFiltered['body'], 'Alice Workflow') !== false, 'Filtered search should find approved Alice profile.');
    $assert($http('/?page=view-profile&id=' . $carolId, null, $cBob)['code'] === 404, 'Pending profile view must return wire HTTP 404.');
    $rViewAlice = $http('/?page=view-profile&id=' . $aliceId, null, $cBob);
    $assert($rViewAlice['code'] === 200 && strpos($rViewAlice['body'], 'Alice Workflow') !== false, 'Approved visible profile view must return 200.');
    $assert(strpos($rViewAlice['body'], '9876543210') === false, 'Public member profile view must not expose mobile number.');

    // Preferences + matches + save from matches
    $csrfBob = $extractCsrf($rViewAlice['body']);
    $http('/?page=preferences', ['csrf_token' => $csrfBob, 'action' => 'save_preferences', 'gender' => 'woman', 'marital_status' => 'any', 'country' => 'India'], $cBob);
    $rMatches = $http('/?page=matches', null, $cBob);
    $assert(strpos($rMatches['body'], 'compatibility') !== false, 'Matches page should show compatibility score when preferences set.');
    $rSaveMatch = $http('/?page=matches', ['csrf_token' => $csrfBob, 'action' => 'toggle_saved_profile', 'profile_user_id' => $aliceId, 'operation' => 'save', 'return_page' => 'matches'], $cBob);
    $assert($rSaveMatch['location'] === '?page=matches', 'Saving from matches should redirect back to ?page=matches.');
    $rMatchesAfterSave = $http('/?page=matches', null, $cBob);
    $assert(strpos($rMatchesAfterSave['body'], 'Remove saved') !== false, 'Matches page should show Remove saved after saving.');

    // Interest + connection + messaging workflow
    $rSendInt = $http('/?page=view-profile&id=' . $aliceId, ['csrf_token' => $csrfBob, 'action' => 'send_interest', 'recipient_id' => $aliceId, 'return_page' => 'view-profile'], $cBob);
    $assert($rSendInt['location'] === '?page=view-profile&id=' . $aliceId, 'send_interest with return_page=view-profile should return to profile.');
    // Alice tries sending reverse interest while pending -> rejected cleanly
    $http('/?page=search', ['csrf_token' => $csrfAlice, 'action' => 'send_interest', 'recipient_id' => $bobId], $cReg);
    $aliceSearchAfter = $http('/?page=search', null, $cReg);
    $assert(strpos($aliceSearchAfter['body'], 'already sent you an interest') !== false, 'Reverse pending interest should direct user to respond on Interests.');

    // Invalid respond_interest -> no fake success
    $http('/?page=interests', ['csrf_token' => $csrfAlice, 'action' => 'respond_interest', 'interest_id' => 9999999, 'response' => 'accepted'], $cReg);
    $aliceInt = $http('/?page=interests', null, $cReg);
    $assert(strpos($aliceInt['body'], 'Request updated.') === false && strpos($aliceInt['body'], 'no longer pending') !== false, 'Invalid interest_id must not produce fake success.');

    // Accept Bob's interest -> connection created
    $interestId = (int) $pdo->query("SELECT id FROM interests WHERE sender_id = $bobId AND recipient_id = $aliceId")->fetchColumn();
    $http('/?page=interests', ['csrf_token' => $csrfAlice, 'action' => 'respond_interest', 'interest_id' => $interestId, 'response' => 'accepted'], $cReg);

    // Non-connection Carol gets 403 on messages with Bob
    $carolAuth = $loginAs($prefix . '-carol@example.test', 'member-secret-123');
    $rCarolMsg = $http('/?page=messages&with=' . $bobId, null, $carolAuth['cookies']);
    $assert($rCarolMsg['code'] === 403 && strpos($rCarolMsg['body'], '<!doctype') === false, 'Unauthorized message view must return clean HTTP 403 before HTML output.');

    // Bob sends message to Alice; Alice reads it -> unread clears; rate limit works
    $http('/?page=messages&with=' . $aliceId, ['csrf_token' => $csrfBob, 'action' => 'send_message', 'recipient_id' => $aliceId, 'body' => 'Hello Alice!'], $cBob);
    $aliceDashUnread = $http('/?page=dashboard', null, $cReg);
    $assert(preg_match('/Unread messages<\/span><strong>1<\/strong>/', $aliceDashUnread['body']) === 1, 'Dashboard should count unread message from active connection.');
    $aliceThread = $http('/?page=messages&with=' . $bobId, null, $cReg);
    $assert($aliceThread['code'] === 200 && strpos($aliceThread['body'], 'Hello Alice!') !== false, 'Accepted connection should view message thread.');

    // Block user -> hidden from interests & dashboard unread, 403 on messages, non-existent block rejected
    $http('/?page=search', ['csrf_token' => $csrfAlice, 'action' => 'block_user', 'blocked_id' => 9999999], $cReg);
    $aliceAfterBadBlock = $http('/?page=search', null, $cReg);
    $assert(strpos($aliceAfterBadBlock['body'], 'The account has been blocked.') === false, 'Blocking non-existent user must not show fake success.');

    $http('/?page=messages&with=' . $bobId, ['csrf_token' => $csrfBob, 'action' => 'send_message', 'recipient_id' => $aliceId, 'body' => 'Unread before block'], $cBob);
    $http('/?page=messages&with=' . $bobId, ['csrf_token' => $csrfAlice, 'action' => 'block_user', 'blocked_id' => $bobId, 'return_page' => 'messages', 'return_with' => $bobId], $cReg);
    $aliceInterestsBlocked = $http('/?page=interests', null, $cReg);
    $assert(strpos($aliceInterestsBlocked['body'], 'with=' . $bobId) === false, 'Blocked user must not appear with Message link on Interests.');
    $aliceDashBlocked = $http('/?page=dashboard', null, $cReg);
    $assert(preg_match('/Unread messages<\/span><strong>0<\/strong>/', $aliceDashBlocked['body']) === 1, 'Blocked sender unread messages must not inflate Dashboard count.');
    $rAliceMsgBlocked = $http('/?page=messages&with=' . $bobId, null, $cReg);
    $assert($rAliceMsgBlocked['code'] === 403, 'Blocked conversation must return HTTP 403.');

    // Admin role promotion guard on suspended account + session invalidation
    $adminAuth = $loginAs($prefix . '-admin@example.test', 'member-secret-123');
    $cAdmin = $adminAuth['cookies'];
    $adminPage = $http('/?page=admin', null, $cAdmin);
    $assert(strpos($adminPage['body'], '+919876543210') !== false, 'Admin page should display registered member mobile numbers.');
    $adminMobileSearch = $http('/?page=admin&user_q=9876543210', null, $cAdmin);
    $assert(strpos($adminMobileSearch['body'], 'Alice Workflow') !== false && strpos($adminMobileSearch['body'], '+919876543210') !== false, 'Admin user search should match mobile numbers.');
    $csrfAdmin = $extractCsrf($adminPage['body']);
    $http('/?page=admin', ['csrf_token' => $csrfAdmin, 'action' => 'admin_update_user', 'user_id' => $bobId, 'status' => 'suspended', 'moderation_note' => $auditPrefix . '-susp'], $cAdmin);
    // Bob's old session invalidated
    $bobAfterSuspend = $http('/?page=dashboard', null, $cBob);
    $assert($bobAfterSuspend['code'] === 302 && strpos($bobAfterSuspend['location'], 'page=login') !== false, 'Suspended user session must be invalidated.');
    // Suspended user cannot be promoted to admin
    $http('/?page=admin', ['csrf_token' => $csrfAdmin, 'action' => 'admin_update_role', 'user_id' => $bobId, 'role' => 'admin', 'moderation_note' => $auditPrefix . '-prom'], $cAdmin);
    $bobRole = $pdo->query("SELECT role FROM users WHERE id = $bobId")->fetchColumn();
    $assert($bobRole === 'user', 'Suspended account must not be promoted to admin.');

    // Search pagination (13 approved profiles in unique city) & literal '%' escaping
    $uniqueCity = 'City-' . $prefix;
    $percentCity = 'City%_' . $prefix;
    for ($si = 1; $si <= 12; $si++) {
        $createUser('sp-' . $si, 'user', 'active', 'approved', $uniqueCity);
    }
    $createUser('sp-pct', 'user', 'active', 'approved', $percentCity);
    $rPage1 = $http('/?page=search&city=' . urlencode($uniqueCity), null, $cReg);
    $assert(strpos($rPage1['body'], 'Showing 1–12 of 12 profiles') !== false, 'Search should show 12 profiles on page 1.');
    $createUser('sp-13', 'user', 'active', 'approved', $uniqueCity);
    $rPage1b = $http('/?page=search&city=' . urlencode($uniqueCity), null, $cReg);
    $rPage2 = $http('/?page=search&city=' . urlencode($uniqueCity) . '&result_page=2', null, $cReg);
    $assert(strpos($rPage1b['body'], 'Showing 1–12 of 13 profiles') !== false, 'Search should paginate 13 profiles (page 1).');
    $assert(strpos($rPage2['body'], 'Showing 13–13 of 13 profiles') !== false, 'Search should paginate 13 profiles (page 2).');
    $rPctSearch = $http('/?page=search&city=' . urlencode('%_'), null, $cReg);
    $assert(strpos($rPctSearch['body'], 'User sp-pct') !== false && strpos($rPctSearch['body'], 'User sp-13') === false, 'Search LIKE wildcards must be escaped literally.');
    $rBadRange = $http('/?page=search&min_age=45&max_age=30', null, $cReg);
    $assert(strpos($rBadRange['body'], 'search-filter-errors') !== false, 'Reversed age range in search must display error.');

    // Password change, forgot/reset password, & account deletion via HTTP
    $http('/?page=settings', ['csrf_token' => $csrfAlice, 'action' => 'change_password', 'current_password' => 'alice-secret-123', 'new_password' => 'alice-new-secret-123', 'password_confirm' => 'alice-new-secret-123'], $cReg);
    $cForgot = [];
    $fg = $http('/?page=forgot-password', null, $cForgot);
    $csrfForgot = $extractCsrf($fg['body']);
    $http('/?page=forgot-password', ['csrf_token' => $csrfForgot, 'action' => 'forgot_password', 'email' => $aliceEmail], $cForgot);
    $fgAfter = $http('/?page=forgot-password', null, $cForgot);
    $assert(preg_match('/token=([a-f0-9]{64})/', $fgAfter['body'], $tm) === 1, 'Dev password reset link should be generated for local loopback.');
    $resetToken = $tm[1];
    $rp = $http('/?page=reset-password&token=' . $resetToken, null, $cForgot);
    $csrfReset = $extractCsrf($rp['body']);
    $http('/?page=reset-password&token=' . $resetToken, [
        'csrf_token' => $csrfReset, 'action' => 'reset_password', 'token' => $resetToken,
        'password' => 'alice-reset-secret-123', 'password_confirm' => 'alice-reset-secret-123',
    ], $cForgot);
    // Old Alice session must be invalidated after reset
    $aliceOldSession = $http('/?page=dashboard', null, $cReg);
    $assert($aliceOldSession['code'] === 302 && strpos($aliceOldSession['location'], 'page=login') !== false, 'Password reset must invalidate active sessions.');

    $aliceRelogin = $loginAs($aliceEmail, 'alice-reset-secret-123');
    $assert($aliceRelogin['res']['location'] === '?page=dashboard', 'Reset password should allow sign-in.');
    $aliceSettings = $http('/?page=settings', null, $aliceRelogin['cookies']);
    $csrfAliceDel = $extractCsrf($aliceSettings['body']);
    $http('/?page=settings', ['csrf_token' => $csrfAliceDel, 'action' => 'delete_account', 'current_password' => 'alice-reset-secret-123', 'confirm_deletion' => '1'], $aliceRelogin['cookies']);
    $aliceStillExists = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE id = $aliceId")->fetchColumn();
    $assert($aliceStillExists === 0, 'Account deletion should remove user via HTTP flow.');

    // Verify PHP error log is empty
    $errors = is_file($errLog) ? trim((string) file_get_contents($errLog)) : '';
    $assert($errors === '', "Expected empty PHP error log, found:\n$errors");

    echo "Workflow regression tests passed.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->prepare('DELETE FROM admin_moderation_actions WHERE note LIKE ?')->execute([$auditPrefix . '%']);
    $pdo->prepare('DELETE FROM login_attempts WHERE email LIKE ?')->execute([$prefix . '%']);
    if ($userIds) {
        $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
        foreach ($userIds as $id) {
            $del->execute([$id]);
        }
    }
    proc_terminate($proc);
    proc_close($proc);

    // Clean temp directory
    $cleanDir = static function (string $dir) use (&$cleanDir): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? $cleanDir($path) : @unlink($path);
        }
        @rmdir($dir);
    };
    $cleanDir($workDir);
}
