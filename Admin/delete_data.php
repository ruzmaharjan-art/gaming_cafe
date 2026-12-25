<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    exit('Unauthorized');
}
include '../db.php';

$type = $_POST['type'] ?? '';
$id   = $_POST['id'] ?? '';

$tables = [
    'customer' => 'customers',
    'station'  => 'stations',
    'booking'  => 'bookings',
    'session'  => 'sessions',
    'payment'  => 'payments'
];

if (isset($tables[$type]) && ctype_digit((string)$id) && (int)$id > 0) {
    $table = $tables[$type];
    $stmt = mysqli_prepare($conn, "DELETE FROM `$table` WHERE id = ?");
    $numeric_id = (int)$id;
    mysqli_stmt_bind_param($stmt, 'i', $numeric_id);
    if (!$stmt || !mysqli_stmt_execute($stmt)) {
        http_response_code(400);
        exit('Delete failed');
    }
}

echo "Deleted";
?>