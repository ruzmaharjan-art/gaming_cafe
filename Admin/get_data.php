<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit();
}
include '../db.php';
require_once '../Customer/availability.php';
require_once '../esewa_config.php';
ensurePaymentSchema($conn);
require_once __DIR__ . '/session_helpers.php';
ensureSessionSchema($conn);

// Helper function to convert query results to array
function fetchAll($conn, $query) {
    $result = mysqli_query($conn, $query);
    $data = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $data[] = $row;
        }
    }
    return $data;
}

// 1. Get stats
$active_sessions = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM sessions WHERE status = 'Active'"))['total'] ?? 0;
$total_revenue   = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(amount) AS total FROM payments WHERE status = 'Paid'"))['total'] ?? 0;
$total_customers = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM customers"))['total'] ?? 0;

// Live station state uses the same availability rules as the customer seat picker.
$live = getLiveStationAvailability($conn);
$stations = $live['stations'] ?? [];
$free_stations = $live['available_count'] ?? 0;
$total_stations = $live['total'] ?? count($stations);

// 2. Get tables
$response = [
    'stats' => [
        'active_sessions' => $active_sessions,
        'total_revenue'   => number_format((float)$total_revenue, 2),
        'free_stations'   => "$free_stations / $total_stations",
        'total_customers' => $total_customers
    ],
    'live' => [
        'available_count' => $free_stations,
        'total' => $total_stations,
        'slot' => $live['slot'] ?? null
    ],
    'customers' => fetchAll($conn, "SELECT * FROM customers ORDER BY id DESC"),
    'stations'  => $stations,
    'bookings'  => fetchAll($conn, "SELECT b.*, p.status AS payment_status, p.method AS payment_method, p.inv AS payment_inv, p.transaction_id AS payment_txn, p.amount AS payment_amount, p.gateway AS payment_gateway FROM bookings b LEFT JOIN payments p ON p.id = b.payment_id ORDER BY b.id DESC"),
    'sessions'  => fetchAll($conn, "SELECT * FROM sessions ORDER BY id DESC"),
    'payments'  => fetchAll($conn, "SELECT * FROM payments ORDER BY id DESC")
];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
echo json_encode($response);
?>
