<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

$token = trim($_POST['delete_token'] ?? '');
if ($token === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Delete token is required.']);
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, file_path FROM photos WHERE delete_token = ?');
$stmt->execute([$token]);
$rows = $stmt->fetchAll();

if (!$rows) {
    http_response_code(404);
    echo json_encode(['error' => 'No matching photos found for that code.']);
    exit;
}

foreach ($rows as $row) {
    @unlink(__DIR__ . '/../' . $row['file_path']);
}

$pdo->prepare('DELETE FROM photos WHERE delete_token = ?')->execute([$token]);
echo json_encode(['success' => true, 'deleted' => count($rows)]);