<?php
$baseUrl = 'http://localhost/visitor-photo-slideshow';

function postUpload(string $url, array $fields): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $fields,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode($body, true)];
}

function assertTest(string $name, bool $cond): void {
    echo ($cond ? "[PASS] " : "[FAIL] ") . $name . PHP_EOL;
}

// Create a valid tiny 10x10 JPEG and a fake .jpg (text file)
$validPath = sys_get_temp_dir() . '/test_valid.jpg';
$im = imagecreatetruecolor(10, 10);
imagejpeg($im, $validPath);
imagedestroy($im);

$fakePath = sys_get_temp_dir() . '/test_fake.jpg';
file_put_contents($fakePath, 'This is NOT a real image');

// Test 1: Reject upload without consent
[$code1, $res1] = postUpload("$baseUrl/api/upload.php", [
    'name' => 'Test User',
    'identifier' => 'test@example.com',
    'photos[0]' => new CURLFile($validPath, 'image/jpeg', 'valid.jpg'),
]);
assertTest('Rejects missing consent (HTTP 400)', $code1 === 400);

// Test 2: Reject fake renamed .jpg file
[$code2, $res2] = postUpload("$baseUrl/api/upload.php", [
    'name' => 'Test User',
    'identifier' => 'test@example.com',
    'consent' => '1',
    'photos[0]' => new CURLFile($fakePath, 'image/jpeg', 'fake.jpg'),
]);
assertTest('Rejects fake renamed image via magic bytes (HTTP 415)', $code2 === 415);

// Test 3: First valid visit
$uniqueId = 'visitor_' . time() . '@example.com';
[$code3, $res3] = postUpload("$baseUrl/api/upload.php", [
    'name' => 'Jay',
    'identifier' => $uniqueId,
    'consent' => '1',
    'photos[0]' => new CURLFile($validPath, 'image/jpeg', 'visit1.jpg'),
]);
assertTest('Accepts first valid upload', $code3 === 200 && $res3['is_returning'] === false);

// Test 4: Returning visit detects previous visitor
[$code4, $res4] = postUpload("$baseUrl/api/upload.php", [
    'name' => 'Jay',
    'identifier' => $uniqueId,
    'consent' => '1',
    'photos[0]' => new CURLFile($validPath, 'image/jpeg', 'visit2.jpg'),
]);
assertTest('Identifies returning visitor on second upload', $code4 === 200 && $res4['is_returning'] === true);

@unlink($validPath);
@unlink($fakePath);