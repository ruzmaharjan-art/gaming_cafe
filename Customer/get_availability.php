<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    http_response_code(403);
    echo json_encode(['valid' => false, 'error' => 'Unauthorized', 'stations' => [], 'available_count' => 0, 'total' => 0]);
    exit();
}

require __DIR__ . '/../db.php';
require __DIR__ . '/availability.php';

$date = trim($_GET['date'] ?? date('Y-m-d'));
$start = trim($_GET['start'] ?? '9:00 AM');
$duration = filter_var($_GET['duration'] ?? 2, FILTER_VALIDATE_INT);
if ($duration === false) {
    $duration = 2;
}

echo json_encode(getStationAvailability($conn, $date, $start, $duration));
