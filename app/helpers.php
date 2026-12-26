<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('Your form session expired. Go back, refresh the page, and try again.');
    }
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function redirect_to_current_page(): void
{
    $page = $_GET['page'] ?? 'home';
    $allowed = ['home', 'about', 'how-it-works', 'safety', 'faq', 'contact', 'privacy', 'terms', 'login', 'register', 'forgot-password', 'reset-password', 'dashboard', 'profile', 'view-profile', 'saved', 'preferences', 'matches', 'settings', 'blocked', 'search', 'interests', 'messages', 'admin'];
    $page = is_string($page) && in_array($page, $allowed, true) ? $page : 'home';
    $location = '?page=' . rawurlencode($page);
    if ($page === 'reset-password' && isset($_GET['token']) && is_string($_GET['token'])
        && preg_match('/\A[a-f0-9]{64}\z/', $_GET['token'])) {
        $location .= '&token=' . rawurlencode($_GET['token']);
    }
    if ($page === 'view-profile') {
        $profileId = $_GET['id'] ?? null;
        $validProfileId = is_string($profileId) ? filter_var($profileId, FILTER_VALIDATE_INT) : false;
        if ($validProfileId !== false && $validProfileId > 0) {
            $location .= '&id=' . $validProfileId;
        }
    }
    if ($page === 'search') {
        $searchParams = [];
        foreach (['q', 'city', 'country', 'education', 'occupation', 'gender', 'marital_status', 'min_age', 'max_age', 'min_height_cm', 'max_height_cm', 'result_page'] as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key]) && $_GET[$key] !== '') {
                $searchParams[$key] = $_GET[$key];
            }
        }
        if ($searchParams) {
            $location .= '&' . http_build_query($searchParams, '', '&', PHP_QUERY_RFC3986);
        }
    }
    if ($page === 'messages') {
        $recipientId = $_GET['with'] ?? null;
        $validRecipientId = is_string($recipientId) ? filter_var($recipientId, FILTER_VALIDATE_INT) : false;
        if ($validRecipientId !== false && $validRecipientId > 0) {
            $location .= '&with=' . $validRecipientId;
        }
        $messagePage = $_GET['message_page'] ?? null;
        $validMessagePage = is_string($messagePage) ? filter_var($messagePage, FILTER_VALIDATE_INT) : false;
        if ($validMessagePage !== false && $validMessagePage > 0 && $validMessagePage <= 1000000) {
            $location .= '&message_page=' . $validMessagePage;
        }
    }
    redirect($location);
}

function post_string(string $key, int $maxLength = 500): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim($value), 0, $maxLength);
}

function age_from_date(string $date): int
{
    return (new DateTimeImmutable($date))->diff(new DateTimeImmutable('today'))->y;
}

function password_reset_link(string $token): ?string
{
    $baseUrl = APP_BASE_URL;
    $parts = parse_url($baseUrl);
    if (!$parts || !isset($parts['scheme'], $parts['host'])) {
        return null;
    }
    $scheme = strtolower($parts['scheme']);
    $host = strtolower($parts['host']);
    $localHttpUrlAllowed = $scheme === 'http'
        && password_reset_dev_display_enabled()
        && in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    if (preg_match('/[\x00-\x20\x7f]/', $baseUrl)
        || (filter_var($baseUrl, FILTER_VALIDATE_URL) === false && !$localHttpUrlAllowed)
        || !in_array($scheme, ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || ($scheme !== 'https' && !$localHttpUrlAllowed)) {
        return null;
    }
    return rtrim($baseUrl, '/') . '/?page=reset-password&token=' . rawurlencode($token);
}

function password_reset_ttl_minutes(): int
{
    return max(1, min(1440, (int) PASSWORD_RESET_TTL_MINUTES));
}

function password_reset_email_ready(): bool
{
    return filter_var(PASSWORD_RESET_EMAIL_ENABLED, FILTER_VALIDATE_BOOLEAN)
        && function_exists('mail')
        && filter_var(PASSWORD_RESET_FROM_EMAIL, FILTER_VALIDATE_EMAIL) !== false;
}

function password_reset_dev_display_enabled(): bool
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $localHost = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
        || preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\]):\d{1,5}\z/', $host) === 1;
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    return APP_ENV === 'development'
        && filter_var(PASSWORD_RESET_DEV_TOKEN_DISPLAY, FILTER_VALIDATE_BOOLEAN)
        && $localHost
        && in_array($remoteAddress, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
}

function send_password_reset_email(string $email, string $resetLink): bool
{
    if (!password_reset_email_ready()) {
        return false;
    }

    $subject = 'Reset your ' . APP_NAME . ' password';
    $body = "We received a request to reset the password for your " . APP_NAME . " account.\r\n\r\n"
        . "Use this link within " . password_reset_ttl_minutes() . " minutes:\r\n"
        . $resetLink . "\r\n\r\n"
        . "If you did not request this, you can ignore this email.";
    $headers = [
        'From: ' . APP_NAME . ' <' . PASSWORD_RESET_FROM_EMAIL . '>',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: PHP/' . PHP_VERSION,
    ];

    set_error_handler(static function (int $severity): bool {
        if ($severity & E_WARNING) {
            error_log('FreeMilaan password reset email delivery emitted a warning.');
            return true;
        }
        return false;
    });
    try {
        $sent = mail($email, $subject, $body, implode("\r\n", $headers));
    } finally {
        restore_error_handler();
    }

    if (!$sent) {
        error_log('FreeMilaan password reset email delivery failed.');
        return false;
    }
    return true;
}

function is_path_inside_directory(string $path, string $baseDirectory): bool
{
    $normPath = rtrim(str_replace('\\', '/', $path), '/');
    $normBase = rtrim(str_replace('\\', '/', $baseDirectory), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $normPath = strtolower($normPath);
        $normBase = strtolower($normBase);
    }
    if ($normBase === '') {
        return str_starts_with($normPath, '/');
    }
    return $normPath === $normBase || str_starts_with($normPath, $normBase . '/');
}

function is_photo_htaccess_protected(string $htaccessPath): bool
{
    if (@is_link($htaccessPath) || !@is_file($htaccessPath)) {
        return false;
    }
    $contents = @file_get_contents($htaccessPath);
    if ($contents === false) {
        return false;
    }
    return preg_match('/^\s*(?:Require\s+all\s+denied|Deny\s+from\s+all)\s*$/im', $contents) === 1;
}

function ensure_profile_photo_directory_protected(string $directory, string $projectRoot, bool $requireWritable): bool
{
    if (!is_path_inside_directory($directory, $projectRoot)) {
        return true;
    }

    $normDir = rtrim(str_replace('\\', '/', $directory), '/');
    $normRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
    $relative = ltrim(substr($normDir, strlen($normRoot)), '/');
    $segments = $relative === '' ? [] : explode('/', $relative);
    $current = rtrim($projectRoot, '\\/');

    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
        $current .= DIRECTORY_SEPARATOR . $segment;
        if (@is_link($current)) {
            return false;
        }
        if (!@is_dir($current)) {
            if (!$requireWritable || (!@mkdir($current, 0700) && !@is_dir($current))) {
                return false;
            }
        }
        if ($requireWritable) {
            $htaccess = $current . DIRECTORY_SEPARATOR . '.htaccess';
            if (@is_link($htaccess)) {
                return false;
            }
            if (@is_file($htaccess)) {
                if (is_photo_htaccess_protected($htaccess)) {
                    continue;
                }
                $existing = @file_get_contents($htaccess);
                if ($existing === false || trim($existing) !== '') {
                    return false;
                }
            }
            $rule = "Require all denied\n";
            if (@file_put_contents($htaccess, $rule, LOCK_EX) !== strlen($rule)) {
                return false;
            }
        }
    }

    return true;
}

function profile_photo_directory_explicit(): bool
{
    return defined('PROFILE_PHOTO_DIR_EXPLICIT') ? (bool) PROFILE_PHOTO_DIR_EXPLICIT : true;
}

function profile_photo_directory_candidates(): array
{
    $primary = rtrim(PROFILE_PHOTO_DIR, DIRECTORY_SEPARATOR);
    if (profile_photo_directory_explicit()) {
        return [$primary];
    }

    $fallback = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profile-photos';
    if ($primary === $fallback || (DIRECTORY_SEPARATOR === '\\' && strcasecmp($primary, $fallback) === 0)) {
        return [$primary];
    }
    return [$primary, $fallback];
}

function profile_photo_directory_prepare(string $directory, bool $requireWritable, bool $strict, string $projectRoot): ?string
{
    $directory = rtrim($directory, DIRECTORY_SEPARATOR);
    if ($directory === '' || @is_link($directory)) {
        if ($strict) {
            throw new DomainException('Photo storage is not configured safely. Contact the site administrator.');
        }
        return null;
    }
    $isWindowsDrivePath = strlen($directory) >= 3
        && ctype_alpha($directory[0])
        && $directory[1] === ':'
        && ($directory[2] === '\\' || $directory[2] === '/');
    $isWindowsUncPath = str_starts_with($directory, '\\\\');
    $isAbsolute = DIRECTORY_SEPARATOR === '\\'
        ? $isWindowsDrivePath || $isWindowsUncPath
        : str_starts_with($directory, '/');
    if (!$isAbsolute) {
        if ($strict) {
            throw new DomainException('Photo storage must use an absolute path. Contact the site administrator.');
        }
        return null;
    }

    if (!$strict && is_path_inside_directory($directory, $projectRoot)) {
        if (!ensure_profile_photo_directory_protected($directory, $projectRoot, $requireWritable)) {
            return null;
        }
    }

    if (!@is_dir($directory)) {
        if (!$requireWritable || (!@mkdir($directory, 0700, true) && !@is_dir($directory))) {
            if ($strict) {
                throw new DomainException('Photo storage is unavailable. Contact the site administrator.');
            }
            return null;
        }
    }
    if ($requireWritable && !@is_writable($directory)) {
        $probe = $directory . DIRECTORY_SEPARATOR . '.write-probe-' . bin2hex(random_bytes(8));
        $handle = @fopen($probe, 'xb');
        if ($handle === false) {
            if ($strict) {
                throw new DomainException('Photo storage is not writable. Contact the site administrator.');
            }
            return null;
        }
        fclose($handle);
        if (!@unlink($probe)) {
            error_log('FreeMilaan could not clean up a temporary photo-storage probe file.');
        }
    }

    return $directory;
}

function profile_photo_directory(bool $requireWritable = true): string
{
    $projectRoot = dirname(__DIR__);
    $explicit = profile_photo_directory_explicit();
    foreach (profile_photo_directory_candidates() as $candidate) {
        $resolved = profile_photo_directory_prepare($candidate, $requireWritable, $explicit, $projectRoot);
        if ($resolved !== null) {
            return $resolved;
        }
    }

    if ($requireWritable) {
        error_log('FreeMilaan profile photo storage is unavailable across default and fallback directories.');
    }
    throw new DomainException('Photo storage is unavailable. Contact the site administrator.');
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / 1024 / 1024, 2) . ' MB';
}

function profile_photo_supported_input_types(): array
{
    $types = [
        'image/jpeg' => ['jpg', IMAGETYPE_JPEG],
        'image/png' => ['png', IMAGETYPE_PNG],
        'image/webp' => ['webp', IMAGETYPE_WEBP],
    ];
    if (defined('IMAGETYPE_AVIF') && function_exists('imagecreatefromavif')) {
        $types['image/avif'] = ['avif', IMAGETYPE_AVIF];
    }
    return $types;
}

function profile_photo_output_formats(): array
{
    $preferred = strtolower(trim((string) PROFILE_PHOTO_OUTPUT_FORMAT));
    if (!in_array($preferred, ['auto', 'avif', 'webp'], true)) {
        $preferred = 'auto';
    }

    $available = [];
    if (function_exists('imageavif')) {
        $available[] = 'avif';
    }
    if (function_exists('imagewebp')) {
        $available[] = 'webp';
    }

    if ($preferred === 'auto') {
        if (!$available) {
            throw new DomainException('Photo compression is unavailable because neither AVIF nor WebP encoding is enabled in PHP GD.');
        }
        return $available;
    }

    if (!in_array($preferred, $available, true)) {
        throw new DomainException('Photo compression to ' . strtoupper($preferred) . ' is unavailable on this server.');
    }
    return [$preferred];
}

function apply_image_exif_orientation(GdImage $image, string $path, string $mime): GdImage
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return $image;
    }

    set_error_handler(static function (int $severity): bool {
        return ($severity & (E_WARNING | E_NOTICE)) !== 0;
    });
    try {
        $exif = exif_read_data($path);
    } finally {
        restore_error_handler();
    }

    $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    if ($orientation < 2 || $orientation > 8) {
        return $image;
    }

    $rotateAngle = 0;
    if (in_array($orientation, [2, 5, 7], true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        imageflip($image, IMG_FLIP_VERTICAL);
    }

    if ($orientation === 3) {
        $rotateAngle = 180;
    } elseif (in_array($orientation, [5, 8], true)) {
        $rotateAngle = 90;
    } elseif (in_array($orientation, [6, 7], true)) {
        $rotateAngle = -90;
    }

    if ($rotateAngle !== 0) {
        $rotated = imagerotate($image, $rotateAngle, 0);
        if ($rotated instanceof GdImage) {
            if ($rotated !== $image) {
                imagedestroy($image);
            }
            $image = $rotated;
        }
    }

    return $image;
}

function resize_profile_photo(GdImage $image, int $maxDimension): GdImage
{
    if (!imageistruecolor($image) && !imagepalettetotruecolor($image)) {
        throw new DomainException('The uploaded image could not be converted for compression.');
    }
    imagealphablending($image, false);
    imagesavealpha($image, true);

    $width = imagesx($image);
    $height = imagesy($image);
    $longest = max($width, $height);
    if ($longest <= $maxDimension) {
        return $image;
    }

    $scale = $maxDimension / $longest;
    $targetWidth = max(1, (int) round($width * $scale));
    $targetHeight = max(1, (int) round($height * $scale));

    $resized = imagecreatetruecolor($targetWidth, $targetHeight);
    if (!$resized instanceof GdImage) {
        throw new DomainException('The uploaded image could not be resized.');
    }
    imagealphablending($resized, false);
    imagesavealpha($resized, true);
    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
    imagefilledrectangle($resized, 0, 0, $targetWidth, $targetHeight, $transparent);

    if (!imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
        imagedestroy($resized);
        throw new DomainException('The uploaded image could not be resized.');
    }

    imagedestroy($image);
    return $resized;
}

function encode_profile_photo(GdImage $image, string $format): ?array
{
    $avifQuality = max(1, min(100, (int) PROFILE_PHOTO_AVIF_QUALITY));
    $avifSpeed = max(0, min(10, (int) PROFILE_PHOTO_AVIF_SPEED));
    $webpQuality = max(1, min(100, (int) PROFILE_PHOTO_WEBP_QUALITY));

    $encoded = false;
    $bytes = '';
    $bufferActive = false;

    set_error_handler(static function (int $severity, string $message) use ($format): bool {
        if ($severity & (E_WARNING | E_NOTICE)) {
            error_log('FreeMilaan ' . strtoupper($format) . ' photo encoding warning: ' . $message);
            return true;
        }
        return false;
    });
    try {
        if (!ob_start()) {
            return null;
        }
        $bufferActive = true;
        if ($format === 'avif' && function_exists('imageavif')) {
            $encoded = imageavif($image, null, $avifQuality, $avifSpeed);
        } elseif ($format === 'webp' && function_exists('imagewebp')) {
            $encoded = imagewebp($image, null, $webpQuality);
        }
        $raw = ob_get_clean();
        $bufferActive = false;
        if ($encoded && is_string($raw) && $raw !== '') {
            $bytes = $raw;
        }
    } finally {
        if ($bufferActive) {
            ob_end_clean();
        }
        restore_error_handler();
    }

    if ($bytes === '') {
        return null;
    }

    return [
        'mime' => 'image/' . $format,
        'extension' => $format,
        'bytes' => $bytes,
        'size' => strlen($bytes),
    ];
}

function decode_validated_profile_photo(string $temporaryPath, int $declaredSize): array
{
    if (!is_uploaded_file($temporaryPath)) {
        throw new DomainException('The uploaded photo could not be verified.');
    }

    $actualSize = filesize($temporaryPath);
    if ($actualSize === false || $actualSize < 1 || $actualSize > PROFILE_PHOTO_MAX_BYTES || $declaredSize !== $actualSize) {
        throw new DomainException('Each photo must be a valid image no larger than ' . (int) (PROFILE_PHOTO_MAX_BYTES / 1024 / 1024) . ' MB.');
    }

    $mimeToExtension = profile_photo_supported_input_types();
    $allowedLabel = isset($mimeToExtension['image/avif'])
        ? 'JPEG, PNG, WebP, and AVIF'
        : 'JPEG, PNG, and WebP';

    set_error_handler(static function (int $severity): bool {
        if ($severity & (E_WARNING | E_NOTICE)) {
            throw new DomainException('The uploaded file is not a valid image.');
        }
        return false;
    });
    try {
        $image = getimagesize($temporaryPath);
    } finally {
        restore_error_handler();
    }
    if ($image === false || empty($image['mime'])) {
        throw new DomainException('Only real ' . $allowedLabel . ' image files are allowed.');
    }

    $mime = $image['mime'];
    if (!isset($mimeToExtension[$mime]) || $image[2] !== $mimeToExtension[$mime][1]) {
        throw new DomainException('Only real ' . $allowedLabel . ' image files are allowed.');
    }

    if ($image[0] < 1 || $image[1] < 1 || $image[0] > 8000 || $image[1] > 8000 || $image[0] * $image[1] > 12000000) {
        throw new DomainException('This image has dimensions that are too large to upload.');
    }

    if (!class_exists('finfo')) {
        throw new DomainException('Image validation is unavailable because the PHP Fileinfo extension is disabled.');
    }
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $fileInfo->file($temporaryPath);
    if ($detectedMime !== $mime) {
        throw new DomainException('The uploaded file content does not match a supported image format.');
    }
    if (!function_exists('imagecreatefromstring')) {
        throw new DomainException('Image decoding is unavailable because the PHP GD extension is disabled.');
    }
    $imageContents = file_get_contents($temporaryPath);
    if ($imageContents === false) {
        throw new DomainException('The uploaded image could not be read for validation.');
    }
    set_error_handler(static function (int $severity): bool {
        if ($severity & (E_WARNING | E_NOTICE)) {
            throw new DomainException('The uploaded image data is corrupt or unsupported.');
        }
        return false;
    });
    try {
        $decodedImage = imagecreatefromstring($imageContents);
    } finally {
        restore_error_handler();
    }
    if (!$decodedImage instanceof GdImage) {
        throw new DomainException('The uploaded image data is corrupt or unsupported.');
    }

    return [
        'mime' => $mime,
        'extension' => $mimeToExtension[$mime][0],
        'size' => $actualSize,
        'image' => $decodedImage,
    ];
}

function validate_profile_photo(string $temporaryPath, int $declaredSize): array
{
    $decoded = decode_validated_profile_photo($temporaryPath, $declaredSize);
    imagedestroy($decoded['image']);

    return [
        'mime' => $decoded['mime'],
        'extension' => $decoded['extension'],
        'size' => $decoded['size'],
    ];
}

function compress_profile_photo(string $temporaryPath, int $declaredSize, ?array $outputFormats = null): array
{
    $formats = $outputFormats ?? profile_photo_output_formats();
    $decoded = decode_validated_profile_photo($temporaryPath, $declaredSize);
    $image = $decoded['image'];

    try {
        $image = apply_image_exif_orientation($image, $temporaryPath, $decoded['mime']);
        $maxDimension = max(200, min(4000, (int) PROFILE_PHOTO_MAX_DIMENSION));
        $image = resize_profile_photo($image, $maxDimension);

        $compressed = null;
        foreach ($formats as $format) {
            $compressed = encode_profile_photo($image, $format);
            if ($compressed !== null) {
                break;
            }
        }
        if ($compressed === null) {
            throw new DomainException('The uploaded photo could not be compressed into AVIF or WebP format.');
        }

        $compressed['original_size'] = $decoded['size'];
        $compressed['width'] = imagesx($image);
        $compressed['height'] = imagesy($image);
        return $compressed;
    } finally {
        if ($image instanceof GdImage) {
            imagedestroy($image);
        }
    }
}

function normalize_uploaded_photos(mixed $upload): array
{
    if (!is_array($upload) || !isset($upload['name'], $upload['tmp_name'], $upload['size'], $upload['error'])
        || !is_array($upload['name']) || !is_array($upload['tmp_name'])
        || !is_array($upload['size']) || !is_array($upload['error'])) {
        throw new DomainException('Choose one or more photos to upload.');
    }

    $files = [];
    foreach ($upload['name'] as $index => $name) {
        $error = $upload['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new DomainException('A photo could not be uploaded. Check the file size and try again.');
        }
        $temporaryPath = $upload['tmp_name'][$index] ?? null;
        $size = $upload['size'][$index] ?? null;
        if (!is_string($name) || !is_string($temporaryPath) || !is_int($size) || $size < 1) {
            throw new DomainException('The uploaded photo data is invalid.');
        }
        $files[] = [
            'name' => $name,
            'tmp_name' => $temporaryPath,
            'size' => $size,
        ];
    }

    if (!$files) {
        throw new DomainException('Choose at least one photo to upload.');
    }
    if (count($files) > PROFILE_PHOTO_MAX_COUNT) {
        throw new DomainException('Upload no more than ' . PROFILE_PHOTO_MAX_COUNT . ' photos at a time.');
    }
    return $files;
}

function save_profile_photos(PDO $pdo, int $userId, array $files): array
{
    $outputFormats = profile_photo_output_formats();
    $processed = [];
    $originalBytes = 0;
    $compressedBytes = 0;
    $formatsUsed = [];

    foreach ($files as $file) {
        $photo = compress_profile_photo($file['tmp_name'], $file['size'], $outputFormats);
        $processed[] = $photo;
        $originalBytes += $photo['original_size'];
        $compressedBytes += $photo['size'];
        $formatsUsed[strtoupper($photo['extension'])] = true;
    }
    $directory = profile_photo_directory();
    $writtenFiles = [];
    $pdo->beginTransaction();

    try {
        $profileLock = $pdo->prepare('SELECT id FROM profiles WHERE user_id = ? FOR UPDATE');
        $profileLock->execute([$userId]);
        if (!$profileLock->fetchColumn()) {
            throw new DomainException('Your profile is unavailable. Refresh and try again.');
        }

        $countStatement = $pdo->prepare('SELECT COUNT(*) FROM profile_photos WHERE user_id = ?');
        $countStatement->execute([$userId]);
        $existingCount = (int) $countStatement->fetchColumn();
        if ($existingCount + count($processed) > PROFILE_PHOTO_MAX_COUNT) {
            throw new DomainException('You can keep up to ' . PROFILE_PHOTO_MAX_COUNT . ' profile photos. Remove a photo before adding another.');
        }

        $autoApprovePhotos = app_boolean_setting_enabled($pdo, 'auto_approve_photos');
        $moderationStatus = $autoApprovePhotos ? 'approved' : 'pending';
        $hasApprovedPrimary = false;
        if ($autoApprovePhotos) {
            $approvedPrimaryStmt = $pdo->prepare(
                "SELECT id FROM profile_photos WHERE user_id = ? AND is_primary = 1 AND moderation_status = 'approved' LIMIT 1"
            );
            $approvedPrimaryStmt->execute([$userId]);
            $hasApprovedPrimary = (bool) $approvedPrimaryStmt->fetchColumn();
            if (!$hasApprovedPrimary && $existingCount > 0 && count($processed) > 0) {
                $pdo->prepare('UPDATE profile_photos SET is_primary = 0 WHERE user_id = ?')->execute([$userId]);
            }
        }

        $insert = $pdo->prepare('INSERT INTO profile_photos (user_id, file_name, mime_type, file_size, moderation_status, is_primary) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($processed as $index => $photo) {
            $attempts = 0;
            do {
                $attempts++;
                $fileName = bin2hex(random_bytes(24)) . '.' . $photo['extension'];
                $destination = $directory . DIRECTORY_SEPARATOR . $fileName;
                $handle = @fopen($destination, 'xb');
            } while ($handle === false && file_exists($destination) && $attempts < 10);
            if ($handle === false) {
                throw new DomainException('A photo could not be saved. Check the photo storage configuration and try again.');
            }
            $writtenFiles[] = $destination;
            $offset = 0;
            try {
                while ($offset < $photo['size']) {
                    $chunk = fwrite($handle, substr($photo['bytes'], $offset));
                    if ($chunk === false || $chunk === 0) {
                        throw new DomainException('A photo could not be saved completely. Check available disk space and try again.');
                    }
                    $offset += $chunk;
                }
            } finally {
                fclose($handle);
            }
            $isPrimary = $autoApprovePhotos
                ? (!$hasApprovedPrimary && $index === 0 ? 1 : 0)
                : ($existingCount === 0 && $index === 0 ? 1 : 0);
            $insert->execute([
                $userId,
                $fileName,
                $photo['mime'],
                $photo['size'],
                $moderationStatus,
                $isPrimary,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($writtenFiles as $path) {
            if (is_file($path) && !unlink($path)) {
                error_log('FreeMilaan could not remove an uncommitted profile photo.');
            }
        }
        throw $exception;
    }

    return [
        'count' => count($processed),
        'formats' => array_keys($formatsUsed),
        'original_bytes' => $originalBytes,
        'compressed_bytes' => $compressedBytes,
        'moderation_status' => $moderationStatus,
    ];
}

function profile_photo_path(string $fileName, bool $requireWritable = false): ?string
{
    if (!preg_match('/\A[a-f0-9]{48}\.(?:jpg|png|webp|avif)\z/', $fileName)) {
        return null;
    }

    $explicit = profile_photo_directory_explicit();
    if ($explicit) {
        $directory = @realpath(profile_photo_directory($requireWritable));
        if ($directory === false) {
            return null;
        }
        $path = @realpath($directory . DIRECTORY_SEPARATOR . $fileName);
        $resolvedDirectory = $path === false ? '' : dirname($path);
        $directoryMatches = DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($resolvedDirectory, $directory) === 0
            : strcmp($resolvedDirectory, $directory) === 0;
        if ($path === false || !$directoryMatches) {
            return null;
        }
        return $path;
    }

    $projectRoot = dirname(__DIR__);
    $anyStorageAvailable = false;
    foreach (profile_photo_directory_candidates() as $candidate) {
        $availableDirectory = profile_photo_directory_prepare($candidate, false, false, $projectRoot);
        if ($availableDirectory === null) {
            continue;
        }
        $anyStorageAvailable = true;
        $directory = @realpath($availableDirectory);
        if ($directory === false) {
            continue;
        }
        $path = @realpath($directory . DIRECTORY_SEPARATOR . $fileName);
        $resolvedDirectory = $path === false ? '' : dirname($path);
        $directoryMatches = DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($resolvedDirectory, $directory) === 0
            : strcmp($resolvedDirectory, $directory) === 0;
        if ($path !== false && $directoryMatches) {
            if ($requireWritable && profile_photo_directory_prepare($availableDirectory, true, false, $projectRoot) === null) {
                throw new DomainException('Photo storage is not writable. Contact the site administrator.');
            }
            return $path;
        }
    }

    if (!$anyStorageAvailable) {
        profile_photo_directory($requireWritable);
    }
    return null;
}

function permanently_delete_account(PDO $pdo, int $userId, string $currentPassword): bool
{
    $pdo->beginTransaction();
    $quarantinedFiles = [];
    $cleanupComplete = true;

    try {
        $accountStatement = $pdo->prepare('SELECT email, password_hash, role, status FROM users WHERE id = ? FOR UPDATE');
        $accountStatement->execute([$userId]);
        $account = $accountStatement->fetch();
        if (!$account || $account['status'] !== 'active' || !password_verify($currentPassword, $account['password_hash'])) {
            throw new DomainException('Your current password is incorrect.');
        }
        if ($account['role'] === 'admin') {
            throw new DomainException('Administrator accounts cannot be deleted here. Ask the database owner to deprovision this account.');
        }

        $photoStatement = $pdo->prepare('SELECT file_name FROM profile_photos WHERE user_id = ? FOR UPDATE');
        $photoStatement->execute([$userId]);
        foreach ($photoStatement->fetchAll(PDO::FETCH_COLUMN) as $fileName) {
            $path = profile_photo_path($fileName, true);
            if (!$path || !is_file($path)) {
                error_log('FreeMilaan could not safely resolve a profile photo during account deletion.');
                $cleanupComplete = false;
                continue;
            }

            $quarantinePath = $path . '.deleting-' . bin2hex(random_bytes(8));
            if (!rename($path, $quarantinePath)) {
                throw new DomainException('Your private photos could not be safely staged for removal. No account data was deleted; contact the site administrator.');
            }
            $quarantinedFiles[] = ['original' => $path, 'quarantined' => $quarantinePath];
        }

        $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$account['email']]);
        $deleteStatement = $pdo->prepare('DELETE FROM users WHERE id = ? AND status = ?');
        $deleteStatement->execute([$userId, 'active']);
        if ($deleteStatement->rowCount() !== 1) {
            throw new DomainException('Your account could not be found. Sign in again and retry.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($quarantinedFiles as $file) {
            if (is_file($file['quarantined']) && !rename($file['quarantined'], $file['original'])) {
                error_log('FreeMilaan could not restore a profile photo after account deletion was rolled back.');
            }
        }
        throw $exception;
    }

    foreach ($quarantinedFiles as $file) {
        if (is_file($file['quarantined']) && !unlink($file['quarantined'])) {
            error_log('FreeMilaan could not clean up a private photo after account deletion.');
            $cleanupComplete = false;
        }
    }

    return $cleanupComplete;
}

function delete_profile_photo(PDO $pdo, int $userId, int $photoId): bool
{
    profile_photo_directory();
    $pdo->beginTransaction();
    $quarantinedPath = null;
    $originalPath = null;

    try {
        $profileLock = $pdo->prepare('SELECT id FROM profiles WHERE user_id = ? FOR UPDATE');
        $profileLock->execute([$userId]);
        $photoStatement = $pdo->prepare('SELECT id, file_name, is_primary FROM profile_photos WHERE id = ? AND user_id = ? FOR UPDATE');
        $photoStatement->execute([$photoId, $userId]);
        $photo = $photoStatement->fetch();
        if (!$photo) {
            throw new DomainException('That photo is no longer available.');
        }

        $originalPath = profile_photo_path($photo['file_name'], true);
        if (!$originalPath || !is_file($originalPath)) {
            error_log('FreeMilaan profile photo record referenced a missing or invalid file.');
            throw new DomainException('The photo file is missing or unavailable. The profile entry was not removed; contact the site administrator.');
        }
        $quarantinedPath = $originalPath . '.deleting-' . bin2hex(random_bytes(8));
        if (!rename($originalPath, $quarantinedPath)) {
            throw new DomainException('The photo could not be removed from storage. Try again or contact the site administrator.');
        }

        $pdo->prepare('DELETE FROM profile_photos WHERE id = ? AND user_id = ?')->execute([$photoId, $userId]);
        if ((int) $photo['is_primary'] === 1) {
            $nextPhoto = $pdo->prepare(
                "SELECT id FROM profile_photos
                 WHERE user_id = ? AND moderation_status <> 'rejected'
                 ORDER BY (moderation_status = 'approved') DESC, created_at, id
                 LIMIT 1"
            );
            $nextPhoto->execute([$userId]);
            $nextId = $nextPhoto->fetchColumn();
            if ($nextId) {
                $pdo->prepare('UPDATE profile_photos SET is_primary = 1 WHERE id = ? AND user_id = ?')->execute([$nextId, $userId]);
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($quarantinedPath && is_file($quarantinedPath) && $originalPath && !rename($quarantinedPath, $originalPath)) {
            error_log('FreeMilaan could not restore a profile photo after a failed deletion.');
        }
        throw $exception;
    }

    if ($quarantinedPath && is_file($quarantinedPath) && !unlink($quarantinedPath)) {
        error_log('FreeMilaan could not clean up a deleted profile photo.');
        return false;
    }
    return true;
}

function app_boolean_setting_enabled(PDO $pdo, string $settingKey): bool
{
    try {
        $statement = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $statement->execute([$settingKey]);
        $value = $statement->fetchColumn();
        return $value !== false && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    } catch (PDOException $exception) {
        error_log('FreeMilaan could not read ' . $settingKey . ' setting: ' . $exception->getMessage());
        return false;
    }
}

function mobile_country_codes(): array
{
    return [
        '+91' => 'IN +91',
        '+1' => 'US/CA +1',
        '+44' => 'UK +44',
        '+61' => 'AU +61',
        '+971' => 'UAE +971',
        '+966' => 'SA +966',
        '+974' => 'QA +974',
        '+65' => 'SG +65',
        '+60' => 'MY +60',
        '+977' => 'NP +977',
        '+880' => 'BD +880',
        '+94' => 'LK +94',
        '+92' => 'PK +92',
        '+49' => 'DE +49',
        '+33' => 'FR +33',
        '+64' => 'NZ +64',
    ];
}
