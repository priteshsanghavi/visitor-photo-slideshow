<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// 1. Validate inputs & explicit consent
$name       = trim($_POST['name'] ?? '');
$identifier = strtolower(trim($_POST['identifier'] ?? '')); // Email or phone
$consent    = ($_POST['consent'] ?? '') === '1';

if ($name === '' || mb_strlen($name) > 100) {
    http_response_code(400);
    echo json_encode(['error' => 'Please enter a valid name (1–100 characters).']);
    exit;
}
if ($identifier === '' || mb_strlen($identifier) < 5) {
    http_response_code(400);
    echo json_encode(['error' => 'Please provide a valid email or phone number to recognize returning visits.']);
    exit;
}
if (!$consent) {
    http_response_code(400);
    echo json_encode(['error' => 'Explicit consent is required before displaying photos publicly.']);
    exit;
}
if (empty($_FILES['photos']) || empty($_FILES['photos']['name'][0])) {
    http_response_code(400);
    echo json_encode(['error' => 'Please select at least one photo.']);
    exit;
}

// 2. Enforce upload count & size limits
$maxFiles = (int) env('MAX_FILES_PER_UPLOAD', 5);
$maxBytes = (int) env('MAX_FILE_SIZE_MB', 5) * 1024 * 1024;
$fileCount = count($_FILES['photos']['name']);

if ($fileCount > $maxFiles) {
    http_response_code(400);
    echo json_encode(['error' => "Maximum {$maxFiles} photos allowed per upload."]);
    exit;
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$processedFiles = [];
$uploadDir = __DIR__ . '/../uploads/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// 3. Validate magic bytes & re-encode via GD (strips all EXIF/GPS data)
for ($i = 0; $i < $fileCount; $i++) {
    $err  = $_FILES['photos']['error'][$i];
    $tmp  = $_FILES['photos']['tmp_name'][$i];
    $size = $_FILES['photos']['size'][$i];

    if ($err !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['error' => 'File upload error occurred. Check file size limits.']);
        exit;
    }
    if ($size > $maxBytes) {
        http_response_code(413);
        echo json_encode(['error' => 'Each photo must be under ' . env('MAX_FILE_SIZE_MB', 5) . ' MB.']);
        exit;
    }

    // Verify actual file content (not browser-supplied MIME)
    $realMime = $finfo->file($tmp);
    if (!in_array($realMime, $allowedMimes, true) || !@getimagesize($tmp)) {
        http_response_code(415);
        echo json_encode(['error' => 'Invalid image file detected. Only real JPG, PNG, and WebP images are allowed.']);
        exit;
    }

    $srcImg = match ($realMime) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png'  => @imagecreatefrompng($tmp),
        'image/webp' => @imagecreatefromwebp($tmp),
        default      => false,
    };

    if (!$srcImg) {
        http_response_code(415);
        echo json_encode(['error' => 'Could not decode image. File may be corrupted.']);
        exit;
    }

    // Resize if larger than 1920px wide (optimizes Smart TV display)
    $origW = imagesx($srcImg);
    $origH = imagesy($srcImg);
    $maxW  = 1920;

    if ($origW > $maxW) {
        $newW = $maxW;
        $newH = (int) round(($origH / $origW) * $newW);
        $dstImg = imagecreatetruecolor($newW, $newH);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($srcImg);
        $srcImg = $dstImg;
    }

    $filename = bin2hex(random_bytes(16)) . '.jpg';
    $destPath = $uploadDir . $filename;

    // Saving fresh JPEG strips all EXIF/GPS metadata
    imagejpeg($srcImg, $destPath, 85);
    imagedestroy($srcImg);

    $processedFiles[] = 'uploads/' . $filename;
}

// 4. Identify returning visitor (salted SHA-256 hash) & queue atomically
$pdo = getDB();
$identifierHash = hash_hmac('sha256', $identifier, env('HASH_SALT', 'dev_salt'));
$retentionDays  = (int) env('PHOTO_RETENTION_DAYS', 30);
$deleteToken    = bin2hex(random_bytes(16));

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, visit_count FROM visitors WHERE identifier_hash = ? FOR UPDATE');
    $stmt->execute([$identifierHash]);
    $existing = $stmt->fetch();

    if ($existing) {
        $visitorId   = (int) $existing['id'];
        $isReturning = 1;
        $pdo->prepare('UPDATE visitors SET display_name = ?, visit_count = visit_count + 1, consent_timestamp = NOW() WHERE id = ?')
            ->execute([$name, $visitorId]);
    } else {
        $isReturning = 0;
        $stmt = $pdo->prepare('INSERT INTO visitors (display_name, identifier_hash, consent_given) VALUES (?, ?, 1)');
        $stmt->execute([$name, $identifierHash]);
        $visitorId = (int) $pdo->lastInsertId();
    }

    $photoStmt = $pdo->prepare(
        'INSERT INTO photos (visitor_id, file_path, delete_token, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))'
    );
    foreach ($processedFiles as $path) {
        $photoStmt->execute([$visitorId, $path, $deleteToken, $retentionDays]);
    }

    // Add visitor session to the FIFO playback queue
    $queueStmt = $pdo->prepare('INSERT INTO slideshow_queue (visitor_id, is_returning, status) VALUES (?, ?, "pending")');
    $queueStmt->execute([$visitorId, $isReturning]);

    $pdo->commit();

    echo json_encode([
        'success'      => true,
        'is_returning' => (bool) $isReturning,
        'uploaded'     => count($processedFiles),
        'delete_token' => $deleteToken,
        'message'      => $isReturning
            ? "Welcome back, {$name}! Your new and previous photos are queued for the display."
            : "Thanks, {$name}! Your photos are queued for the display."
    ]);
} catch (Throwable $e) {
    $pdo->rollBack();
    foreach ($processedFiles as $path) {
        @unlink(__DIR__ . '/../' . $path);
    }
    http_response_code(500);
    echo json_encode(['error' => 'Server error while saving upload.']);
} 