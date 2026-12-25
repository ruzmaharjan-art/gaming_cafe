<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    exit('Unauthorized');
}
include '../db.php';
require_once '../Customer/availability.php';
require_once '../esewa_config.php';
ensurePaymentSchema($conn);

$type = $_POST['type'] ?? '';
$id = (int)($_POST['id'] ?? 0);

function finishSave($conn, $statement) {
    if (!$statement || !mysqli_stmt_execute($statement)) {
        http_response_code(400);
        exit('Save failed: ' . mysqli_error($conn));
    }
    echo 'Success';
    exit();
}

if ($type === 'customer') {
    $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? ''); $tier = trim($_POST['tier'] ?? 'Standard');
    $balance = (float)($_POST['balance'] ?? 0);

    if (!preg_match('/^\d{10}$/', $phone)) {
        http_response_code(400);
        exit('Phone number must be exactly 10 digits.');
    }

    if ($id) {
        $stmt = mysqli_prepare($conn, 'UPDATE customers SET name=?, email=?, phone=?, tier=?, balance=? WHERE id=?');
        mysqli_stmt_bind_param($stmt, 'ssssdi', $name, $email, $phone, $tier, $balance, $id);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO customers (name, email, phone, tier, balance) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssssd', $name, $email, $phone, $tier, $balance);
    }
    finishSave($conn, $stmt);

} elseif ($type === 'station_status') {
    $status = $_POST['status'] ?? '';
    if (!in_array($status, ['free', 'busy', 'maint'], true) || !$id) {
        http_response_code(400);
        exit('Save failed: invalid station status.');
    }
    $user = $status === 'free' ? '-' : trim($_POST['user'] ?? '-');
    $stmt = mysqli_prepare($conn, 'UPDATE stations SET status=?, user=? WHERE id=?');
    mysqli_stmt_bind_param($stmt, 'ssi', $status, $user, $id);
    finishSave($conn, $stmt);

} elseif ($type === 'station') {
    $name = trim($_POST['name'] ?? ''); $type_ = trim($_POST['type_name'] ?? '');
    $status = trim($_POST['status'] ?? 'free'); $user = trim($_POST['user'] ?? '-');
    if ($status === 'free') $user = '-';

    if ($id) {
        $stmt = mysqli_prepare($conn, 'UPDATE stations SET name=?, type=?, status=?, user=? WHERE id=?');
        mysqli_stmt_bind_param($stmt, 'ssssi', $name, $type_, $status, $user, $id);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO stations (name, type, status, user) VALUES (?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssss', $name, $type_, $status, $user);
    }
    finishSave($conn, $stmt);

} elseif ($type === 'booking_status') {
    $status = trim($_POST['status'] ?? '');
    if (!$id || !in_array($status, ['Pending', 'Confirmed', 'Cancelled'], true)) {
        http_response_code(400);
        exit('Invalid booking status.');
    }
    $exists = mysqli_prepare($conn, 'SELECT id, payment_id FROM bookings WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($exists, 'i', $id);
    mysqli_stmt_execute($exists);
    $bookingRow = mysqli_fetch_assoc(mysqli_stmt_get_result($exists));
    if (!$bookingRow) {
        http_response_code(404);
        exit('Booking not found.');
    }
    $stmt = mysqli_prepare($conn, 'UPDATE bookings SET status = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    if (!$stmt || !mysqli_stmt_execute($stmt)) {
        http_response_code(400);
        exit('Save failed: ' . mysqli_error($conn));
    }
    if ($status === 'Cancelled' && !empty($bookingRow['payment_id'])) {
        $paymentId = (int)$bookingRow['payment_id'];
        $active = mysqli_prepare($conn, "SELECT id FROM bookings WHERE payment_id = ? AND status IN ('Pending','Confirmed') LIMIT 1");
        mysqli_stmt_bind_param($active, 'i', $paymentId);
        mysqli_stmt_execute($active);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($active))) {
            // All bookings on this payment are closed: release an unpaid payment.
            $failPay = mysqli_prepare($conn, "UPDATE payments SET status = 'Failed' WHERE id = ? AND status = 'Pending'");
            mysqli_stmt_bind_param($failPay, 'i', $paymentId);
            mysqli_stmt_execute($failPay);
        }
    }
    echo 'Success';
    exit();

} elseif ($type === 'payment_status') {
    // Quick status change from the payments list (used to verify a cafe QR payment).
    $status = trim($_POST['status'] ?? '');
    if (!$id || !in_array($status, ['Paid', 'Pending', 'Failed'], true)) {
        http_response_code(400);
        exit('Invalid payment status.');
    }
    $exists = mysqli_prepare($conn, 'SELECT id, status, gateway, transaction_id FROM payments WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($exists, 'i', $id);
    mysqli_stmt_execute($exists);
    $paymentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($exists));
    if (!$paymentRow) {
        http_response_code(404);
        exit('Payment not found.');
    }
    if ($status === 'Paid' && ($paymentRow['gateway'] ?? '') === 'esewa_qr' && trim((string)($paymentRow['transaction_id'] ?? '')) === '') {
        http_response_code(400);
        exit('Ask the customer for the eSewa transaction code before marking this as Paid.');
    }
    if ($status === 'Paid') {
        $stmt = mysqli_prepare($conn, "UPDATE payments SET status = 'Paid', paid_at = COALESCE(paid_at, NOW()) WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
    } else {
        $stmt = mysqli_prepare($conn, 'UPDATE payments SET status = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    }
    if (!$stmt || !mysqli_stmt_execute($stmt)) {
        http_response_code(400);
        exit('Save failed: ' . mysqli_error($conn));
    }

    // Rejecting a cafe QR payment cancels its still-active bookings so the
    // seats are released for other customers.
    if ($status === 'Failed' && ($paymentRow['gateway'] ?? '') === 'esewa_qr') {
        $cancel = mysqli_prepare($conn, "UPDATE bookings SET status = 'Cancelled' WHERE payment_id = ? AND status IN ('Pending','Confirmed')");
        mysqli_stmt_bind_param($cancel, 'i', $id);
        mysqli_stmt_execute($cancel);
    }

    echo 'Success';
    exit();

} elseif ($type === 'booking') {
    $customer = trim($_POST['customer'] ?? ''); $station = trim($_POST['station'] ?? '');
    $date = trim($_POST['date'] ?? ''); $start = trim($_POST['start_time'] ?? '');
    $end = trim($_POST['end_time'] ?? ''); $status = trim($_POST['status'] ?? 'Pending');
    $allowed_statuses = ['Pending', 'Confirmed', 'Cancelled'];

    if ($customer === '' || $station === '') {
        http_response_code(400);
        exit('Customer and station are required.');
    }
    if (!in_array($status, $allowed_statuses, true)) {
        http_response_code(400);
        exit('Invalid booking status.');
    }
    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        http_response_code(400);
        exit('Choose a valid booking date.');
    }
    $startObject = DateTime::createFromFormat('!H:i', $start) ?: DateTime::createFromFormat('!H:i:s', $start);
    $endObject = DateTime::createFromFormat('!H:i', $end) ?: DateTime::createFromFormat('!H:i:s', $end);
    if (!$startObject || !$endObject) {
        http_response_code(400);
        exit('Choose valid start and end times.');
    }
    $startSql = $startObject->format('H:i:s');
    $endSql = $endObject->format('H:i:s');
    if ($endSql <= $startSql) {
        http_response_code(400);
        exit('End time must be after the start time.');
    }

    $stationCheck = mysqli_prepare($conn, 'SELECT id FROM stations WHERE name = ? LIMIT 1');
    mysqli_stmt_bind_param($stationCheck, 's', $station);
    mysqli_stmt_execute($stationCheck);
    if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stationCheck))) {
        http_response_code(400);
        exit('Selected station does not exist.');
    }

    mysqli_begin_transaction($conn);
    if (in_array($status, ['Pending', 'Confirmed'], true)) {
        $conflictSql = "SELECT id FROM bookings WHERE station = ? AND date = ? AND status IN ('Pending', 'Confirmed') AND start_time < ? AND end_time > ?"
            . ($id ? ' AND id <> ?' : '') . ' LIMIT 1';
        $conflict = mysqli_prepare($conn, $conflictSql);
        if ($id) {
            mysqli_stmt_bind_param($conflict, 'ssssi', $station, $date, $endSql, $startSql, $id);
        } else {
            mysqli_stmt_bind_param($conflict, 'ssss', $station, $date, $endSql, $startSql);
        }
        mysqli_stmt_execute($conflict);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($conflict))) {
            mysqli_rollback($conn);
            http_response_code(400);
            exit('This station already has an overlapping booking for that time.');
        }
    }
    if ($id) {
        $stmt = mysqli_prepare($conn, 'UPDATE bookings SET customer=?, station=?, date=?, start_time=?, end_time=?, status=? WHERE id=?');
        mysqli_stmt_bind_param($stmt, 'ssssssi', $customer, $station, $date, $startSql, $endSql, $status, $id);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO bookings (customer, station, date, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssssss', $customer, $station, $date, $startSql, $endSql, $status);
    }
    if (!$stmt || !mysqli_stmt_execute($stmt)) { mysqli_rollback($conn); http_response_code(400); exit('Save failed: booking could not be saved.'); }
    if (!mysqli_commit($conn)) { mysqli_rollback($conn); http_response_code(400); exit('Save failed: transaction could not be committed.'); }
    echo 'Success'; exit();

} elseif ($type === 'session') {
    require_once __DIR__ . '/session_helpers.php';
    ensureSessionSchema($conn);

    $customer = trim($_POST['customer'] ?? '');
    $station  = trim($_POST['station'] ?? '');
    $date     = trim($_POST['date'] ?? '');
    $startRaw = trim($_POST['start'] ?? '');
    $duration = trim($_POST['duration'] ?? '');
    $status   = trim($_POST['status'] ?? 'Active');

    if ($customer === '' || $station === '' || $date === '' || $startRaw === '' || $duration === '') {
        http_response_code(400);
        exit('Customer, date, station, start time and duration are required.');
    }
    $start = normalizeSessionTime($startRaw);
    if ($start === '') {
        http_response_code(400);
        exit('Choose a valid start time.');
    }
    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        http_response_code(400);
        exit('Choose a valid session date.');
    }
    $stationCheck = mysqli_prepare($conn, 'SELECT id FROM stations WHERE name = ? LIMIT 1');
    mysqli_stmt_bind_param($stationCheck, 's', $station);
    mysqli_stmt_execute($stationCheck);
    if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stationCheck))) {
        http_response_code(400);
        exit('Choose a valid station from the list.');
    }
    $durationMinutes = (int)round(sessionDurationMinutes($duration));
    if ($durationMinutes <= 0) {
        http_response_code(400);
        exit('Choose a valid duration (for example, 2 Hours or 1 Hour 30 Minutes).');
    }
    if ($durationMinutes > SESSION_MAX_MINUTES) {
        http_response_code(400);
        exit('Duration cannot be more than 24 hours.');
    }
    if (!in_array($status, ['Active', 'Ended'], true)) $status = 'Active';

    // Store a canonical duration label and always derive cost from minutes on the server.
    $duration = formatSessionDuration($durationMinutes);
    $cost = sessionCostForMinutes($durationMinutes);

    if ($id) {
        $stmt = mysqli_prepare($conn, 'UPDATE sessions SET customer=?, station=?, date=?, start=?, duration=?, cost=?, status=? WHERE id=?');
        mysqli_stmt_bind_param($stmt, 'sssssdsi', $customer, $station, $date, $start, $duration, $cost, $status, $id);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO sessions (customer, station, date, start, duration, cost, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'sssssds', $customer, $station, $date, $start, $duration, $cost, $status);
    }
    finishSave($conn, $stmt);

} elseif ($type === 'payment') {
    $inv            = trim($_POST['inv'] ?? '');
    $customer       = trim($_POST['customer'] ?? '');
    $amount         = (float)($_POST['amount'] ?? 0);
    $method         = trim($_POST['method'] ?? 'Cash');
    $status         = trim($_POST['status'] ?? 'Paid');
    $transaction_id = trim($_POST['transaction_id'] ?? '');

    if ($inv === '' || $customer === '') {
        http_response_code(400);
        exit('Invoice number and customer are required.');
    }
    if ($amount < 0) {
        http_response_code(400);
        exit('Amount cannot be negative.');
    }
    if (!in_array($method, ['eSewa', 'eSewa QR', 'Card', 'Cash', 'Wallet'], true)) {
        $method = 'Cash';
    }
    if (!in_array($status, ['Paid', 'Pending', 'Failed'], true)) {
        http_response_code(400);
        exit('Invalid payment status.');
    }
    $transactionValue = $transaction_id !== '' ? $transaction_id : null;

    // Keep the eSewa gateway marker and transaction_uuid aligned with the method
    // so an admin-created Pending eSewa payment can also be paid from My Bookings.
    $existingPayment = null;
    if ($id) {
        $lookup = mysqli_prepare($conn, 'SELECT gateway, transaction_uuid FROM payments WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($lookup, 'i', $id);
        mysqli_stmt_execute($lookup);
        $existingPayment = mysqli_fetch_assoc(mysqli_stmt_get_result($lookup));
    }
    $gateway = null;
    if ($method === 'eSewa') {
        $gateway = 'esewa';
    } elseif ($method === 'eSewa QR') {
        $gateway = 'esewa_qr';
    }
    $uuid = null;
    if ($method === 'eSewa') {
        $existingUuid = trim((string)($existingPayment['transaction_uuid'] ?? ''));
        $uuid = $existingUuid !== '' ? $existingUuid : 'GC-' . strtoupper(bin2hex(random_bytes(8)));
    }

    if ($id) {
        $stmt = mysqli_prepare($conn, "UPDATE payments SET inv=?, customer=?, amount=?, method=?, status=?, transaction_id=?, gateway=?, transaction_uuid=?, paid_at = IF(? = 'Paid', COALESCE(paid_at, NOW()), paid_at) WHERE id=?");
        mysqli_stmt_bind_param($stmt, 'ssdssssssi', $inv, $customer, $amount, $method, $status, $transactionValue, $gateway, $uuid, $status, $id);
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO payments (inv, customer, amount, method, status, transaction_id, gateway, transaction_uuid, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, IF(? = 'Paid', NOW(), NULL))");
        mysqli_stmt_bind_param($stmt, 'ssdssssss', $inv, $customer, $amount, $method, $status, $transactionValue, $gateway, $uuid, $status);
    }
    finishSave($conn, $stmt);
}

echo "Success";
?>