<?php
session_start();
include 'db.php';
require __DIR__ . '/Customer/availability.php';
require __DIR__ . '/esewa_config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'customer') {
    header("Location: index.php");
    exit();
}

ensurePaymentSchema($conn);

if (isset($_POST['submit_booking'])) {
    $redirect = 'Customer/index.php?msg=';
    $fail = static function ($message) use ($redirect) {
        header('Location: ' . $redirect . urlencode($message));
        exit();
    };
    $logged_user = $_SESSION['user'];
    $raw_seats = trim($_POST['selected_seats'] ?? '');
    $booking_date = $_POST['selected_date'] ?? '';
    $start_input = trim($_POST['start_time'] ?? '');
    $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
    if ($raw_seats === '') $fail('No stations selected.');
    $seats_array = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw_seats)))));
    if (!$seats_array || count($seats_array) > 4) $fail('Select between 1 and 4 stations.');
    $date_object = DateTime::createFromFormat('!Y-m-d', $booking_date);
    if (!$date_object || $date_object->format('Y-m-d') !== $booking_date || $booking_date < date('Y-m-d')) $fail('Choose a valid date that is not in the past.');
    if ($duration === false || $duration < 2 || $duration > 5) $fail('Duration must be between 2 and 5 hours.');
    $payment_method = strtolower(trim($_POST['payment_method'] ?? 'esewa_qr'));
    if (!in_array($payment_method, ['esewa', 'cash', 'esewa_qr'], true)) $fail('Choose a valid payment method.');
    $availability = getStationAvailability($conn, $booking_date, $start_input, $duration);
    if (!$availability['valid']) $fail($availability['error'] ?? 'Choose a valid start time.');
    if ($availability['slot_passed']) $fail('The selected start time has already passed.');
    $start_time_formatted = $availability['start_time'];
    $end_time_formatted = $availability['end_time'];
    $stations_by_name = [];
    foreach ($availability['stations'] as $station) {
        $stations_by_name[$station['name']] = $station;
    }
    $unavailable_messages = [
        'maintenance' => 'is under maintenance.',
        'booked' => 'is already booked for the selected time.',
        'busy' => 'is currently in use.',
        'past' => 'is not available because the selected time has already passed.'
    ];
    foreach ($seats_array as $station_name) {
        if (!isset($stations_by_name[$station_name])) $fail('One selected station does not exist.');
        if (!$stations_by_name[$station_name]['available']) {
            $reason = $stations_by_name[$station_name]['reason'];
            $fail($station_name . ' ' . ($unavailable_messages[$reason] ?? 'is not available for the selected time.'));
        }
    }
    $customer_stmt = mysqli_prepare($conn, 'SELECT name FROM customers WHERE email = ? OR username = ? LIMIT 1');
    mysqli_stmt_bind_param($customer_stmt, 'ss', $logged_user, $logged_user);
    mysqli_stmt_execute($customer_stmt);
    $customer_row = mysqli_fetch_assoc(mysqli_stmt_get_result($customer_stmt));
    $customer_name = $customer_row['name'] ?? $logged_user;
    $total_amount = round(5 + 1, 2); // Flat booking price Rs 5 + booking fee Rs 1 per booking
    mysqli_begin_transaction($conn);
    $booking_stmt = mysqli_prepare($conn, "INSERT INTO bookings (customer, station, date, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, 'Pending')");
    $conflict_stmt = mysqli_prepare($conn, "SELECT id FROM bookings WHERE station = ? AND date = ? AND status IN ('Pending', 'Confirmed') AND start_time < ? AND end_time > ? LIMIT 1");
    $lock_stmt = mysqli_prepare($conn, 'SELECT id FROM stations WHERE name = ? LIMIT 1 FOR UPDATE');
    $created_booking_ids = [];
    foreach ($seats_array as $station_name) {
        mysqli_stmt_bind_param($lock_stmt, 's', $station_name);
        mysqli_stmt_execute($lock_stmt);
        mysqli_stmt_get_result($lock_stmt)->fetch_assoc();
        mysqli_stmt_bind_param($conflict_stmt, 'ssss', $station_name, $booking_date, $end_time_formatted, $start_time_formatted);
        mysqli_stmt_execute($conflict_stmt);
        if (mysqli_stmt_get_result($conflict_stmt)->fetch_assoc()) { mysqli_rollback($conn); $fail('One selected station already has a conflicting booking.'); }
        mysqli_stmt_bind_param($booking_stmt, 'sssss', $customer_name, $station_name, $booking_date, $start_time_formatted, $end_time_formatted);
        if (!mysqli_stmt_execute($booking_stmt)) { mysqli_rollback($conn); $fail('Could not create the booking.'); }
        $created_booking_ids[] = (int)mysqli_insert_id($conn);
    }
    $invoice_num = '#INV-' . strtoupper(bin2hex(random_bytes(4)));

    if ($payment_method === 'esewa') {
        // Payment stays Pending until esewa_success.php verifies the signed callback.
        $gateway = 'esewa';
        $transaction_uuid = 'GC-' . strtoupper(bin2hex(random_bytes(8)));
        $payment_stmt = mysqli_prepare($conn, "INSERT INTO payments (inv, customer, amount, method, status, gateway, transaction_uuid) VALUES (?, ?, ?, 'eSewa', 'Pending', ?, ?)");
        mysqli_stmt_bind_param($payment_stmt, 'ssdss', $invoice_num, $customer_name, $total_amount, $gateway, $transaction_uuid);
    } elseif ($payment_method === 'esewa_qr') {
        // Cafe eSewa QR: customer pays from their own eSewa app, then submits the
        // transaction code. Stays Pending until an admin verifies it.
        $gateway = 'esewa_qr';
        $payment_stmt = mysqli_prepare($conn, "INSERT INTO payments (inv, customer, amount, method, status, gateway) VALUES (?, ?, ?, 'eSewa QR', 'Pending', ?)");
        mysqli_stmt_bind_param($payment_stmt, 'ssds', $invoice_num, $customer_name, $total_amount, $gateway);
    } else {
        // Pay at cafe: admin marks the payment Paid when cash is collected.
        $payment_stmt = mysqli_prepare($conn, "INSERT INTO payments (inv, customer, amount, method, status) VALUES (?, ?, ?, 'Cash', 'Pending')");
        mysqli_stmt_bind_param($payment_stmt, 'ssd', $invoice_num, $customer_name, $total_amount);
    }
    if (!mysqli_stmt_execute($payment_stmt)) { mysqli_rollback($conn); $fail('Could not create the booking payment.'); }
    $payment_id = (int)mysqli_insert_id($conn);

    $link_stmt = mysqli_prepare($conn, 'UPDATE bookings SET payment_id = ? WHERE id = ?');
    foreach ($created_booking_ids as $created_id) {
        mysqli_stmt_bind_param($link_stmt, 'ii', $payment_id, $created_id);
        if (!mysqli_stmt_execute($link_stmt)) { mysqli_rollback($conn); $fail('Could not link the booking payment.'); }
    }
    if (!mysqli_commit($conn)) { mysqli_rollback($conn); $fail('Could not complete the booking payment.'); }

    if ($payment_method === 'esewa') {
        header('Location: esewa_initiate.php?payment_id=' . $payment_id);
        exit();
    }
    if ($payment_method === 'esewa_qr') {
        header('Location: esewa_qr.php?payment_id=' . $payment_id);
        exit();
    }

    $msg = 'Reservation request submitted for ' . implode(', ', $seats_array) . '. Pay NRS ' . number_format($total_amount, 2) . ' at the cafe. Awaiting admin confirmation.';
    header('Location: ' . $redirect . urlencode($msg));
    exit();

} else {
    header("Location: customer/index.php");
    exit();
}
?>