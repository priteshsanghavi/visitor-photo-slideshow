<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

$pdo = getDB();
$maxSlides    = (int) env('MAX_SLIDES_PER_BATCH', 10);
$duration     = (int) env('SLIDE_DURATION_MS', 5000);
$priorityOnly = isset($_GET['priority_only']) && $_GET['priority_only'] === '1';

try {
    $pdo->beginTransaction();

    // 1. Always check the FIFO priority queue first
    $stmt = $pdo->query("
        SELECT q.id, q.visitor_id, q.is_returning, v.display_name, v.visit_count
        FROM slideshow_queue q
        JOIN visitors v ON v.id = q.visitor_id
        WHERE q.status = 'pending'
        ORDER BY q.id ASC
        LIMIT 1
        FOR UPDATE
    ");
    $batch = $stmt->fetch();

    if ($batch) {
        $pdo->prepare("UPDATE slideshow_queue SET status = 'played' WHERE id = ?")
            ->execute([$batch['id']]);

        $photoStmt = $pdo->prepare("
            SELECT file_path, uploaded_at
            FROM photos
            WHERE visitor_id = ? AND expires_at > NOW()
            ORDER BY uploaded_at DESC, id DESC
            LIMIT ?
        ");
        $photoStmt->bindValue(1, (int) $batch['visitor_id'], PDO::PARAM_INT);
        $photoStmt->bindValue(2, $maxSlides, PDO::PARAM_INT);
        $photoStmt->execute();
        $photos = $photoStmt->fetchAll();

        $pdo->commit();

        echo json_encode([
            'mode'         => 'priority',
            'visitor_name' => $batch['display_name'],
            'is_returning' => (bool) $batch['is_returning'],
            'visit_count'  => (int) $batch['visit_count'],
            'duration_ms'  => $duration,
            'photos'       => $photos,
        ]);
        exit;
    }

    $pdo->commit();

    // If display is just checking for a priority interrupt while already in ambient mode
    if ($priorityOnly) {
        echo json_encode(['mode' => 'none']);
        exit;
    }

    // 2. No pending priority uploads -> return recent unexpired photos for ambient loop
    $ambientStmt = $pdo->query("
        SELECT p.file_path, p.uploaded_at, v.display_name AS visitor_name
        FROM photos p
        JOIN visitors v ON v.id = p.visitor_id
        WHERE p.expires_at > NOW()
        ORDER BY p.uploaded_at DESC, p.id DESC
        LIMIT 15
    ");
    $ambientPhotos = $ambientStmt->fetchAll();

    if (count($ambientPhotos) > 0) {
        echo json_encode([
            'mode'        => 'ambient',
            'duration_ms' => $duration,
            'photos'      => $ambientPhotos,
        ]);
        exit;
    }

    // 3. Database has zero photos -> show Welcome screen
    echo json_encode([
        'mode'        => 'idle',
        'duration_ms' => $duration,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch queue.']);
}