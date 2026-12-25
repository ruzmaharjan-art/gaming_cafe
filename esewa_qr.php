<?php
/**
 * Cafe eSewa QR payment page.
 *
 * The customer scans the cafe QR with their own eSewa app, pays the exact
 * amount, then submits the eSewa transaction code here. The payment stays
 * Pending until an admin checks the cafe eSewa app and marks it Paid.
 */
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: index.php');
    exit();
}
include 'db.php';
require __DIR__ . '/Customer/account_helpers.php';
require __DIR__ . '/esewa_config.php';
require __DIR__ . '/esewa_result.php';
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
    $paymentId = (int)($booking['payment_id'] ?? 0);
}

if ($paymentId <= 0) {
    $errorRedirect('Payment record not found. Please create a new booking.');
}

$stmt = mysqli_prepare($conn, 'SELECT id, inv, customer, amount, method, status, gateway, transaction_id, paid_at FROM payments WHERE id = ? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $paymentId);
mysqli_stmt_execute($stmt);
$payment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$payment) {
    $errorRedirect('Payment record not found.');
}

// Ownership: the payment must belong to this customer or to a linked booking.
$ownerStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM bookings WHERE payment_id = ? AND customer = ?');
mysqli_stmt_bind_param($ownerStmt, 'is', $paymentId, $customerName);
mysqli_stmt_execute($ownerStmt);
$ownerCount = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($ownerStmt))['total'] ?? 0);
if (strcasecmp((string)$payment['customer'], $customerName) !== 0 && $ownerCount === 0) {
    $errorRedirect('You do not have permission to view this payment.');
}

if (($payment['gateway'] ?? '') !== 'esewa_qr') {
    $errorRedirect('This payment is not a cafe QR payment.');
}

// Linked bookings: used for details and to release the seat if none remain active.
$activeStmt = mysqli_prepare(
    $conn,
    "SELECT id, station, date, start_time, end_time
     FROM bookings WHERE payment_id = ? AND status IN ('Pending', 'Confirmed')
     ORDER BY date, start_time"
);
mysqli_stmt_bind_param($activeStmt, 'i', $paymentId);
mysqli_stmt_execute($activeStmt);
$activeBookings = [];
$activeResult = mysqli_stmt_get_result($activeStmt);
while ($row = mysqli_fetch_assoc($activeResult)) {
    $activeBookings[] = $row;
}

$startsAt = null;
if ($activeBookings) {
    $first = $activeBookings[0];
    $startsAt = $first['date'] . ' ' . $first['start_time'];
}

$qrPath = 'assets/payments/esewa_qr.png';
$qrExists = is_file(__DIR__ . '/' . $qrPath);
$amountLabel = 'NRS ' . number_format((float)$payment['amount'], 2);
$submittedCode = trim((string)($payment['transaction_id'] ?? ''));
$isPaid = strcasecmp((string)$payment['status'], 'Paid') === 0;
$isPending = strcasecmp((string)$payment['status'], 'Pending') === 0;

/* ---------------- Handle transaction code submission ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $backUrl = 'esewa_qr.php?payment_id=' . $paymentId;

    if ($isPaid) {
        header('Location: Customer/bookings.php?msg=' . urlencode('This payment is already verified and paid.'));
        exit();
    }
    if (!$isPending) {
        $errorRedirect('This payment is no longer pending. Please create a new booking.');
    }
    if (!$activeBookings) {
        $failStmt = mysqli_prepare($conn, "UPDATE payments SET status = 'Failed' WHERE id = ? AND status = 'Pending'");
        mysqli_stmt_bind_param($failStmt, 'i', $paymentId);
        mysqli_stmt_execute($failStmt);
        $errorRedirect('These bookings are no longer active. Please create a new booking.');
    }

    $rawCode = trim((string)($_POST['esewa_txn'] ?? ''));
    $code = preg_replace('/\s+/', '', $rawCode);

    // First submission also requires a future start time; corrections are allowed.
    if ($submittedCode === '' && $startsAt !== null && strtotime($startsAt) <= time()) {
        $errorRedirect('The start time for this booking has already passed.');
    }

    if (strlen($code) < 4 || strlen($code) > 100) {
        header('Location: ' . $backUrl . '&err=' . urlencode('Enter the eSewa transaction code from your payment receipt (at least 4 characters).'));
        exit();
    }
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $code)) {
        header('Location: ' . $backUrl . '&err=' . urlencode('The transaction code may only contain letters, numbers, dots, dashes and underscores.'));
        exit();
    }

    $update = mysqli_prepare($conn, "UPDATE payments SET transaction_id = ? WHERE id = ? AND status = 'Pending' AND gateway = 'esewa_qr'");
    mysqli_stmt_bind_param($update, 'si', $code, $paymentId);
    mysqli_stmt_execute($update);

    header('Location: ' . $backUrl . '&submitted=1');
    exit();
}

$noticeErr = trim((string)($_GET['err'] ?? ''));
$justSubmitted = isset($_GET['submitted']);

/* ---------------- Already paid: show the shared result page ---------------- */
if ($isPaid) {
    renderEsewaResult([
        'tone' => 'success',
        'badge' => 'eSewa Payment Verified',
        'heading' => 'Payment confirmed',
        'lead' => 'Thanks! The cafe has verified your eSewa payment for this booking.',
        'details' => [
            'Invoice' => $payment['inv'],
            'Amount' => $amountLabel,
            'Transaction ID' => $submittedCode !== '' ? $submittedCode : '-',
            'Status' => 'Paid',
        ],
        'notice' => 'Your booking is still Pending until an admin confirms it. You will see it change to Confirmed in My Bookings.',
        'primary' => ['href' => 'Customer/bookings.php', 'label' => 'View My Bookings'],
        'secondary' => ['href' => 'Customer/index.php', 'label' => 'Book Another Seat'],
    ]);
    exit();
}

/* ---------------- Code already submitted: awaiting admin verification ---------------- */
if ($submittedCode !== '' && !$justSubmitted && !isset($_GET['edit'])) {
    $details = ['Invoice' => $payment['inv'], 'Amount' => $amountLabel, 'Transaction ID' => $submittedCode, 'Status' => 'Pending verification'];
    foreach ($activeBookings as $row) {
        $details['Booking #' . $row['id']] = $row['station'] . ' · ' . date('D, M j, Y', strtotime($row['date'])) . ' · ' . date('g:i A', strtotime($row['start_time'])) . ' – ' . date('g:i A', strtotime($row['end_time']));
    }
    renderEsewaResult([
        'tone' => 'warn',
        'badge' => 'Awaiting Verification',
        'heading' => 'Transaction code received',
        'lead' => 'We have your eSewa transaction code. The cafe will check it against the eSewa app and mark this payment as paid.',
        'details' => $details,
        'notice' => 'Your seat is held while we verify. This usually takes a few minutes during opening hours. You can close this page safely.',
        'primary' => ['href' => 'Customer/bookings.php', 'label' => 'View My Bookings'],
        'secondary' => ['href' => 'esewa_qr.php?payment_id=' . $paymentId . '&edit=1', 'label' => 'Correct Transaction Code'],
    ]);
    exit();
}

$allowEdit = isset($_GET['edit']) || $justSubmitted || $noticeErr !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Pay with eSewa | GamingZone</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        min-height: 100vh; padding: 28px 16px;
        font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, Roboto, sans-serif;
        color: #f7f3f3; background:
            radial-gradient(800px 460px at 10% -10%, rgba(225, 29, 46, .16), transparent 65%),
            radial-gradient(700px 420px at 110% 110%, rgba(225, 29, 46, .08), transparent 65%),
            #070708;
        display: grid; place-items: start center;
    }
    .brand { display: inline-flex; align-items: center; gap: 10px; margin-bottom: 20px; font-weight: 800; font-size: 18px; letter-spacing: -.02em; }
    .brand-mark {
        width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center;
        background: linear-gradient(145deg, #ef2436, #a80f1d); color: #fff; font-size: 18px;
        box-shadow: 0 8px 22px rgba(225, 29, 46, .34), inset 0 1px 0 rgba(255, 255, 255, .25);
    }
    .brand span:last-child { color: #ff4757; }
    .wrap { width: 100%; max-width: 470px; }
    .card {
        background: linear-gradient(180deg, #121216, #0d0d11); border: 1px solid rgba(255, 255, 255, .09);
        border-radius: 20px; padding: 26px 24px 24px; box-shadow: 0 30px 80px rgba(0, 0, 0, .55);
    }
    .pill {
        display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px; border-radius: 999px;
        font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
        color: #f5b942; background: rgba(245, 185, 66, .1); border: 1px solid rgba(245, 185, 66, .24); margin-bottom: 12px;
    }
    .pill::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    h1 { font-size: 22px; font-weight: 750; letter-spacing: -.025em; line-height: 1.2; margin-bottom: 7px; }
    .lead { color: #9d9599; font-size: 13.5px; line-height: 1.6; }
    .amount-bar {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        margin-top: 16px; padding: 13px 15px; border-radius: 12px;
        background: rgba(8, 8, 11, .5); border: 1px solid rgba(255, 255, 255, .09);
    }
    .amount-bar span { color: #9d9599; font-size: 12px; }
    .amount-bar strong { font-size: 19px; font-weight: 800; color: #fff; }
    .qr-shell {
        margin-top: 16px; padding: 16px; border-radius: 16px; background: #fff;
        display: grid; place-items: center; border: 1px solid rgba(255, 255, 255, .12);
    }
    .qr-shell img { display: block; width: 100%; max-width: 260px; height: auto; }
    .qr-missing { color: #555; font-size: 13px; text-align: center; padding: 40px 10px; }
    .steps { margin-top: 16px; display: grid; gap: 9px; }
    .step { display: flex; gap: 10px; align-items: flex-start; font-size: 12.5px; color: #b9b2b5; line-height: 1.5; }
    .step b {
        flex: 0 0 20px; width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center;
        background: rgba(255, 255, 255, .07); border: 1px solid rgba(255, 255, 255, .12);
        color: #fff; font-size: 11px; font-weight: 700;
    }
    .step em { color: #fff; font-style: normal; font-weight: 650; }
    .warn {
        margin-top: 14px; padding: 11px 13px; border-radius: 11px; font-size: 12px; line-height: 1.55;
        color: #f6e2ba; background: rgba(245, 185, 66, .08); border: 1px solid rgba(245, 185, 66, .24);
    }
    .err {
        margin-top: 14px; padding: 11px 13px; border-radius: 11px; font-size: 12.5px; line-height: 1.55;
        color: #f3d9db; background: rgba(225, 29, 46, .1); border: 1px solid rgba(225, 29, 46, .26);
    }
    .ok {
        margin-top: 14px; padding: 11px 13px; border-radius: 11px; font-size: 12.5px; line-height: 1.55;
        color: #c9f4dd; background: rgba(61, 220, 132, .09); border: 1px solid rgba(61, 220, 132, .26);
    }
    form { margin-top: 18px; }
    label { display: block; font-size: 12px; font-weight: 650; color: #d6cfd0; margin-bottom: 7px; }
    input[type="text"] {
        width: 100%; padding: 12px 14px; border-radius: 11px; font-family: inherit; font-size: 14px;
        color: #fff; background: rgba(8, 8, 11, .6); border: 1px solid rgba(255, 255, 255, .13);
        letter-spacing: .04em;
    }
    input[type="text"]:focus { outline: none; border-color: rgba(255, 92, 107, .6); box-shadow: 0 0 0 3px rgba(225, 29, 46, .16); }
    .hint { margin-top: 7px; font-size: 11.5px; color: #746d71; line-height: 1.5; }
    button {
        margin-top: 15px; width: 100%; padding: 13px 18px; border: 0; border-radius: 11px;
        font-family: inherit; font-size: 13.5px; font-weight: 700; color: #fff; cursor: pointer;
        background: linear-gradient(110deg, #b81620, #ed2733); box-shadow: 0 10px 24px rgba(225, 29, 46, .3);
    }
    button:hover { filter: brightness(1.08); }
    .links { margin-top: 16px; display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; }
    .links a { color: #9d9599; font-size: 12px; text-decoration: none; }
    .links a:hover { color: #fff; text-decoration: underline; }
    .bookings { margin-top: 14px; border-top: 1px solid rgba(255, 255, 255, .07); padding-top: 13px; display: grid; gap: 7px; }
    .booking-row { display: flex; justify-content: space-between; gap: 10px; font-size: 12px; color: #b9b2b5; }
    .booking-row b { color: #fff; font-weight: 650; }
    .foot { margin-top: 16px; text-align: center; font-size: 11px; color: #746d71; }
    @media (max-width: 480px) {
        .card { padding: 22px 18px 20px; border-radius: 17px; }
        h1 { font-size: 20px; }
        .qr-shell img { max-width: 230px; }
    }
</style>
</head>
<body>
<div class="wrap">
    <a class="brand" href="Customer/index.php">
        <span class="brand-mark">&#20992;</span>
        <span>GamingZone<span>.</span></span>
    </a>

    <main class="card">
        <span class="pill">eSewa &middot; Pending</span>
        <h1>Pay with eSewa</h1>
        <p class="lead">Scan the code below with your eSewa app, pay the exact amount, then enter the transaction code.</p>

        <div class="amount-bar">
            <span>Amount to pay</span>
            <strong><?php echo htmlspecialchars($amountLabel); ?></strong>
        </div>

        <?php if ($qrExists): ?>
            <div class="qr-shell">
                <img src="<?php echo htmlspecialchars($qrPath); ?>" alt="Cafe eSewa QR code" width="260" height="260">
            </div>
        <?php else: ?>
            <div class="qr-shell"><p class="qr-missing">The eSewa QR code has not been uploaded yet. Please pay at the counter instead.</p></div>
        <?php endif; ?>

        <div class="steps">
            <div class="step"><b>1</b><span>Open the <em>eSewa app</em> and choose <em>Scan &amp; Pay</em>.</span></div>
            <div class="step"><b>2</b><span>Scan this code and pay <em><?php echo htmlspecialchars($amountLabel); ?></em> exactly.</span></div>
            <div class="step"><b>3</b><span>Copy the <em>transaction code</em> from your eSewa receipt and paste it below.</span></div>
        </div>

        <div class="warn">Pay the exact amount only. Your booking stays <strong>Pending</strong> until the cafe verifies your payment and confirms the seat.</div>

        <?php if ($noticeErr !== ''): ?>
            <div class="err"><?php echo htmlspecialchars($noticeErr); ?></div>
        <?php elseif ($justSubmitted): ?>
            <div class="ok">Transaction code submitted. We will verify it against the eSewa app shortly.</div>
        <?php endif; ?>

        <form method="POST" action="esewa_qr.php?payment_id=<?php echo $paymentId; ?>">
            <label for="esewa_txn">eSewa transaction code</label>
            <input type="text" id="esewa_txn" name="esewa_txn" value="<?php echo htmlspecialchars($submittedCode); ?>" placeholder="e.g. 9A7B2C1D3E" autocomplete="off" spellcheck="false" maxlength="100" required>
            <p class="hint">Found in your eSewa payment receipt under &ldquo;Transaction ID&rdquo; or &ldquo;Reference&rdquo;.</p>
            <button type="submit"><?php echo $submittedCode !== '' ? 'Update Transaction Code' : 'Submit Transaction Code'; ?></button>
        </form>

        <?php if ($activeBookings): ?>
            <div class="bookings">
                <?php foreach ($activeBookings as $row): ?>
                    <div class="booking-row">
                        <span><?php echo htmlspecialchars($row['station']); ?> &middot; <?php echo htmlspecialchars(date('D, M j', strtotime($row['date']))); ?></span>
                        <b><?php echo htmlspecialchars(date('g:i A', strtotime($row['start_time'])) . ' – ' . date('g:i A', strtotime($row['end_time']))); ?></b>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="links">
            <a href="Customer/bookings.php">My Bookings</a>
            <a href="Customer/index.php">Back to booking</a>
        </div>
        <p class="foot">Invoice <?php echo htmlspecialchars($payment['inv']); ?> &middot; GamingZone Gaming Cafe</p>
    </main>
</div>
</body>
</html>
