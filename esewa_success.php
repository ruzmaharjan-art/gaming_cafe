<?php
/**
 * eSewa ePay v2 success callback.
 * eSewa redirects here with ?data=<base64 JSON>. We verify the HMAC signature
 * and the transaction fields before marking the payment as Paid.
 */
include 'db.php';
require __DIR__ . '/esewa_config.php';
require __DIR__ . '/esewa_result.php';
ensurePaymentSchema($conn);

header('Cache-Control: no-store, no-cache, must-revalidate');
$config = esewaConfig();

$viewBookings = ['label' => 'View My Bookings', 'href' => 'Customer/bookings.php'];
$bookAgain = ['label' => 'Book another station', 'href' => 'Customer/index.php'];

$failVerification = static function (string $reason, array $details = []) use ($viewBookings, $bookAgain) {
    renderEsewaResult([
        'title' => 'Payment verification failed | GamingZone',
        'tone' => 'error',
        'badge' => 'eSewa Payment',
        'heading' => 'We could not verify this payment',
        'lead' => $reason,
        'details' => $details,
        'notice' => 'If money was deducted from your eSewa wallet, please contact the cafe counter with your eSewa transaction code. Do not pay again until staff confirm the status.',
        'primary' => $viewBookings,
        'secondary' => $bookAgain,
    ]);
    exit();
};

$data = esewaDecodeCallbackData($_GET['data'] ?? null);
if (!$data) {
    $failVerification('The payment response was missing or unreadable.');
}

$uuid = trim((string)($data['transaction_uuid'] ?? ''));
$status = strtoupper(trim((string)($data['status'] ?? '')));
$productCode = trim((string)($data['product_code'] ?? ''));
$totalAmount = trim((string)($data['total_amount'] ?? ''));
$transactionCode = trim((string)($data['transaction_code'] ?? ''));

if (!esewaVerifyCallbackData($data, $config['secret_key'])) {
    $failVerification('The eSewa signature could not be verified, so the payment was not accepted.');
}

$payment = esewaFindPaymentByUuid($conn, $uuid);
if (!$payment) {
    $failVerification('We could not find a matching booking payment for this eSewa transaction.');
}
if (strtolower((string)($payment['gateway'] ?? '')) !== 'esewa') {
    $failVerification('This payment record is not linked to eSewa.');
}
if ($transactionCode === '') {
    $failVerification('eSewa did not return a transaction code, so the payment could not be recorded.', [
        'Invoice' => $payment['inv'],
        'Amount' => 'NRS ' . number_format((float)$payment['amount'], 2),
    ]);
}

if ($productCode !== (string)$config['product_code']) {
    $failVerification('The merchant code in the eSewa response did not match this website.');
}

if ($status !== 'COMPLETE') {
    $failVerification('eSewa reported that this payment is not complete (status: ' . ($status !== '' ? $status : 'unknown') . ').', [
        'Invoice' => $payment['inv'],
        'Amount' => 'NRS ' . number_format((float)$payment['amount'], 2),
    ]);
}

if (abs((float)$totalAmount - (float)$payment['amount']) > 0.009) {
    $failVerification('The amount returned by eSewa did not match the invoice amount.', [
        'Invoice' => $payment['inv'],
        'Expected amount' => 'NRS ' . number_format((float)$payment['amount'], 2),
    ]);
}

$paymentId = (int)$payment['id'];
$alreadyPaid = strcasecmp((string)$payment['status'], 'Paid') === 0;

if (!$alreadyPaid) {
    $update = mysqli_prepare($conn, "UPDATE payments SET status = 'Paid', transaction_id = ?, paid_at = NOW() WHERE id = ? AND status <> 'Paid'");
    mysqli_stmt_bind_param($update, 'si', $transactionCode, $paymentId);
    mysqli_stmt_execute($update);
}

$txnCode = $transactionCode !== '' ? $transactionCode : (string)($payment['transaction_id'] ?? '');

$bookingsStmt = mysqli_prepare($conn, 'SELECT station, status FROM bookings WHERE payment_id = ? ORDER BY id ASC');
mysqli_stmt_bind_param($bookingsStmt, 'i', $paymentId);
mysqli_stmt_execute($bookingsStmt);
$bookingsResult = mysqli_stmt_get_result($bookingsStmt);
$stations = [];
$hasActiveBooking = false;
while ($row = mysqli_fetch_assoc($bookingsResult)) {
    $stations[] = $row['station'];
    if (in_array($row['status'], ['Pending', 'Confirmed'], true)) {
        $hasActiveBooking = true;
    }
}

$details = [
    'Invoice' => $payment['inv'],
    'Amount paid' => 'NRS ' . number_format((float)$payment['amount'], 2),
    'Payment method' => 'eSewa',
    'eSewa transaction code' => $txnCode !== '' ? $txnCode : 'Not provided',
    'Booking status' => $hasActiveBooking ? 'Pending admin confirmation' : 'Cancelled / inactive',
];

if ($alreadyPaid) {
    renderEsewaResult([
        'title' => 'Payment already recorded | GamingZone',
        'tone' => 'success',
        'badge' => 'Paid via eSewa',
        'heading' => 'Payment already recorded',
        'lead' => 'This eSewa payment has already been verified. No duplicate payment was recorded.',
        'details' => $details,
        'primary' => $viewBookings,
        'secondary' => $bookAgain,
    ]);
    exit();
}

if ($hasActiveBooking) {
    renderEsewaResult([
        'title' => 'Payment successful | GamingZone',
        'tone' => 'success',
        'badge' => 'Paid via eSewa',
        'heading' => 'Payment successful',
        'lead' => 'Your eSewa payment has been verified. Your booking request is now waiting for admin confirmation.',
        'details' => $details,
        'notice' => 'Your station is held while the admin reviews the request. You can track it anytime in My Bookings.',
        'primary' => $viewBookings,
        'secondary' => $bookAgain,
    ]);
    exit();
}

renderEsewaResult([
    'title' => 'Payment received | GamingZone',
    'tone' => 'warn',
    'badge' => 'Paid via eSewa',
    'heading' => 'Payment received, booking inactive',
    'lead' => 'Your eSewa payment was verified, but the linked booking is no longer active (it may have been cancelled).',
    'details' => $details,
    'notice' => 'Please contact the cafe counter with your eSewa transaction code so staff can transfer this payment to a new booking or arrange a refund.',
    'primary' => $viewBookings,
    'secondary' => $bookAgain,
]);
