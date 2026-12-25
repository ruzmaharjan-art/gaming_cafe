<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: index.php');
    exit();
}
include 'db.php';
require __DIR__ . '/Customer/account_helpers.php';
require __DIR__ . '/esewa_config.php';
ensurePaymentSchema($conn);

$logged_user = $_SESSION['user'];
$customer = findCustomer($conn, $logged_user);
$customerName = $customer['name'] ?? $logged_user;

$paymentId = (int)($_GET['payment_id'] ?? 0);
$bookingId = (int)($_GET['booking_id'] ?? 0);

$errorRedirect = static function (string $message) {
    header('Location: Customer/bookings.php?err=' . urlencode($message));
    exit();
};

if ($bookingId > 0) {
    $stmt = mysqli_prepare($conn, 'SELECT id, payment_id, date, start_time, status FROM bookings WHERE id = ? AND customer = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'is', $bookingId, $customerName);
    mysqli_stmt_execute($stmt);
    $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$booking) {
        $errorRedirect('Booking not found.');
    }
    if (!in_array($booking['status'], ['Pending', 'Confirmed'], true)) {
        $errorRedirect('This booking is no longer active.');
    }
    if (strtotime($booking['date'] . ' ' . $booking['start_time']) <= time()) {
        $errorRedirect('The start time for this booking has already passed.');
    }
    $paymentId = (int)($booking['payment_id'] ?? 0);
}

if ($paymentId <= 0) {
    $errorRedirect('Payment record not found. Please create a new booking.');
}

$stmt = mysqli_prepare($conn, 'SELECT id, inv, customer, amount, method, status, gateway, transaction_uuid FROM payments WHERE id = ? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $paymentId);
mysqli_stmt_execute($stmt);
$payment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$payment) {
    $errorRedirect('Payment record not found.');
}

// Ownership check: the payment must belong to this customer or a linked booking.
$ownerStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM bookings WHERE payment_id = ? AND customer = ?');
mysqli_stmt_bind_param($ownerStmt, 'is', $paymentId, $customerName);
mysqli_stmt_execute($ownerStmt);
$ownerCount = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($ownerStmt))['total'] ?? 0);
if (strcasecmp((string)$payment['customer'], $customerName) !== 0 && $ownerCount === 0) {
    $errorRedirect('You do not have permission to pay for this booking.');
}

if (strcasecmp((string)$payment['status'], 'Paid') === 0) {
    header('Location: Customer/bookings.php?msg=' . urlencode('This booking is already paid.'));
    exit();
}
if (strcasecmp((string)$payment['status'], 'Pending') !== 0) {
    $errorRedirect('This payment is no longer pending. Please create a new booking.');
}
if (strtolower((string)$payment['method']) !== 'esewa' || ($payment['gateway'] ?? '') !== 'esewa') {
    $errorRedirect('This booking is set to pay at the cafe, not online with eSewa.');
}

$activeStmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total, MIN(CONCAT(date, ' ', start_time)) AS starts_at
     FROM bookings WHERE payment_id = ? AND status IN ('Pending', 'Confirmed')"
);
mysqli_stmt_bind_param($activeStmt, 'i', $paymentId);
mysqli_stmt_execute($activeStmt);
$activeInfo = mysqli_fetch_assoc(mysqli_stmt_get_result($activeStmt));

if ((int)($activeInfo['total'] ?? 0) === 0) {
    $failStmt = mysqli_prepare($conn, "UPDATE payments SET status = 'Failed' WHERE id = ? AND status = 'Pending'");
    mysqli_stmt_bind_param($failStmt, 'i', $paymentId);
    mysqli_stmt_execute($failStmt);
    $errorRedirect('These bookings are no longer active. Please create a new booking.');
}
if (!empty($activeInfo['starts_at']) && strtotime($activeInfo['starts_at']) <= time()) {
    $errorRedirect('The start time for this booking has already passed.');
}

// Keep a stable transaction_uuid per payment so multiple tabs / retries map to the same invoice.
$uuid = trim((string)($payment['transaction_uuid'] ?? ''));
if ($uuid === '') {
    $uuid = 'GC-' . $paymentId . '-' . strtoupper(bin2hex(random_bytes(5)));
    $gateway = 'esewa';
    $method = 'eSewa';
    $update = mysqli_prepare($conn, 'UPDATE payments SET transaction_uuid = ?, gateway = ?, method = ? WHERE id = ?');
    mysqli_stmt_bind_param($update, 'sssi', $uuid, $gateway, $method, $paymentId);
    mysqli_stmt_execute($update);
    $payment['transaction_uuid'] = $uuid;
}

$config = esewaConfig();
if (trim((string)$config['product_code']) === '' || trim((string)$config['secret_key']) === '') {
    $errorRedirect('Online eSewa payments are not set up yet. Please choose Pay at cafe or contact the counter.');
}
$fields = esewaBuildFormFields($payment);
$amountLabel = 'NRS ' . number_format((float)$payment['amount'], 2);

header('Cache-Control: no-store, no-cache, must-revalidate');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Redirecting to eSewa | GamingZone</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        min-height: 100vh; display: grid; place-items: center; padding: 28px 16px;
        font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, Roboto, sans-serif;
        color: #f7f3f3; background:
            radial-gradient(800px 460px at 10% -10%, rgba(225, 29, 46, .16), transparent 65%),
            radial-gradient(700px 420px at 110% 110%, rgba(225, 29, 46, .08), transparent 65%),
            #070708;
    }
    .card {
        width: 100%; max-width: 460px; text-align: center; padding: 36px 30px 30px;
        background: linear-gradient(180deg, #121216, #0d0d11); border: 1px solid rgba(255, 255, 255, .09);
        border-radius: 20px; box-shadow: 0 30px 80px rgba(0, 0, 0, .55);
    }
    .spinner {
        width: 52px; height: 52px; margin: 0 auto 20px; border-radius: 50%;
        border: 3px solid rgba(255, 255, 255, .1); border-top-color: #60bb46;
        animation: spin 0.9s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    h1 { font-size: 21px; font-weight: 750; letter-spacing: -.02em; margin-bottom: 8px; }
    p { color: #9d9599; font-size: 13.5px; line-height: 1.6; }
    .amount { color: #fff; font-weight: 700; }
    .invoice { display: inline-block; margin-top: 12px; padding: 5px 11px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #d6cfd0; background: rgba(255, 255, 255, .05); border: 1px solid rgba(255, 255, 255, .09); }
    button {
        margin-top: 22px; width: 100%; padding: 13px 18px; border: 0; border-radius: 11px;
        font-family: inherit; font-size: 13.5px; font-weight: 700; color: #fff; cursor: pointer;
        background: linear-gradient(110deg, #b81620, #ed2733);
        box-shadow: 0 10px 24px rgba(225, 29, 46, .3);
    }
    button:hover { filter: brightness(1.08); }
    .hint { margin-top: 14px; font-size: 11px; color: #746d71; }
    .cancel { display: inline-block; margin-top: 16px; color: #9d9599; font-size: 12px; text-decoration: none; }
    .cancel:hover { color: #fff; text-decoration: underline; }
</style>
</head>
<body>
    <main class="card">
        <div class="spinner" aria-hidden="true"></div>
        <h1>Redirecting to eSewa&hellip;</h1>
        <p>Complete your payment of <span class="amount"><?php echo htmlspecialchars($amountLabel); ?></span> on the secure eSewa page. Do not close this window.</p>
        <span class="invoice">Invoice <?php echo htmlspecialchars($payment['inv']); ?></span>

        <form id="esewaForm" method="POST" action="<?php echo htmlspecialchars($config['form_url']); ?>">
            <?php foreach ($fields as $name => $value): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($name); ?>" value="<?php echo htmlspecialchars($value); ?>">
            <?php endforeach; ?>
            <button type="submit">Continue to eSewa</button>
        </form>

        <p class="hint">If you are not redirected automatically, press the button above.</p>
        <a class="cancel" href="Customer/bookings.php">Cancel and return to My Bookings</a>
    </main>
    <script>document.getElementById('esewaForm').submit();</script>
</body>
</html>
