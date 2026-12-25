<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../index.php');
    exit();
}
include '../db.php';
require_once __DIR__ . '/account_helpers.php';
require_once __DIR__ . '/../esewa_config.php';
ensurePaymentSchema($conn);

$logged_user = $_SESSION['user'];
$message = '';
$message_type = 'success';

if (isset($_GET['msg']) && trim((string)$_GET['msg']) !== '') {
    $message = trim((string)$_GET['msg']);
}
if (isset($_GET['err']) && trim((string)$_GET['err']) !== '') {
    $message = trim((string)$_GET['err']);
    $message_type = 'error';
}

$customer = findCustomer($conn, $logged_user) ?? ['name' => $logged_user, 'tier' => 'Standard', 'profile_image' => null];
$name = $customer['name'] ?? $logged_user;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    mysqli_begin_transaction($conn);
    $find = mysqli_prepare(
        $conn,
        "SELECT b.station, b.date, b.start_time, b.status, b.payment_id, p.status AS payment_status
         FROM bookings b LEFT JOIN payments p ON p.id = b.payment_id
         WHERE b.id = ? AND b.customer = ? AND b.status IN ('Confirmed','Pending') LIMIT 1"
    );
    mysqli_stmt_bind_param($find, 'is', $booking_id, $name);
    mysqli_stmt_execute($find);
    $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
    $can_cancel = $booking && strtotime($booking['date'] . ' ' . $booking['start_time']) > time();

    if (!$can_cancel) {
        mysqli_rollback($conn);
        $message = 'This booking cannot be cancelled.';
        $message_type = 'error';
    } else {
        $update = mysqli_prepare($conn, "UPDATE bookings SET status='Cancelled' WHERE id=? AND customer=?");
        mysqli_stmt_bind_param($update, 'is', $booking_id, $name);
        $cancelled = mysqli_stmt_execute($update);
        $payment_status = $booking['payment_status'] ?? null;

        if ($cancelled && !empty($booking['payment_id'])) {
            $payment_id = (int)$booking['payment_id'];
            $still_active = mysqli_prepare($conn, "SELECT id FROM bookings WHERE payment_id = ? AND status IN ('Pending','Confirmed') LIMIT 1");
            mysqli_stmt_bind_param($still_active, 'i', $payment_id);
            mysqli_stmt_execute($still_active);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($still_active))) {
                // All bookings on this payment are gone, so release any unpaid payment.
                $fail_payment = mysqli_prepare($conn, "UPDATE payments SET status = 'Failed' WHERE id = ? AND status = 'Pending'");
                mysqli_stmt_bind_param($fail_payment, 'i', $payment_id);
                mysqli_stmt_execute($fail_payment);
            }
        }

        if ($cancelled && mysqli_commit($conn)) {
            if ($payment_status !== null && strcasecmp((string)$payment_status, 'Paid') === 0) {
                $message = 'Booking cancelled. This booking is already marked Paid, so please contact the cafe counter for a refund.';
            } else {
                $message = 'Booking cancelled.';
            }
        } else {
            mysqli_rollback($conn);
            $message = 'Cancellation failed.';
            $message_type = 'error';
        }
    }
}

$list = mysqli_prepare(
    $conn,
    'SELECT b.id, b.station, b.date, b.start_time, b.end_time, b.status,
            p.id AS payment_id, p.inv, p.amount AS payment_amount, p.method AS payment_method,
            p.status AS payment_status, p.transaction_id
     FROM bookings b LEFT JOIN payments p ON p.id = b.payment_id
     WHERE b.customer = ? ORDER BY b.date DESC, b.start_time DESC'
);
mysqli_stmt_bind_param($list, 's', $name);
mysqli_stmt_execute($list);
$result = mysqli_stmt_get_result($list);
$bookings = [];
while ($row = mysqli_fetch_assoc($result)) {
    $bookings[] = $row;
}

function formatBookingDate(string $date): string
{
    $timestamp = strtotime($date);
    return $timestamp !== false ? date('D, M j, Y', $timestamp) : $date;
}

function formatBookingTime(string $time): string
{
    $timestamp = strtotime($time);
    return $timestamp !== false ? date('g:i A', $timestamp) : $time;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>My Bookings | GamingZone</title>
    <link rel="stylesheet" href="style.css?v=20261223-6">
</head>
<body>
    <div class="top-accent"></div>
    <?php renderAccountTopbar($customer, 'bookings'); ?>
    <main class="account-page">
        <div class="account-header">
            <div>
                <span class="account-eyebrow">Customer Account</span>
                <h1>My Bookings</h1>
                <p class="account-subtitle">New requests stay pending until an admin confirms them. eSewa payments are marked paid once the cafe verifies your transaction code.</p>
            </div>
            <a class="back-btn" href="index.php"><span aria-hidden="true">&#8592;</span> Back to account</a>
        </div>

        <?php if ($message !== ''): ?>
            <div class="account-alert <?php echo $message_type === 'error' ? 'error' : 'success'; ?>" role="status">
                <span class="alert-icon" aria-hidden="true"><?php echo $message_type === 'error' ? '!' : '&#10003;'; ?></span>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <section class="account-card">
            <div class="account-card-head">
                <h2>Reservations</h2>
                <span class="count-pill"><?php echo count($bookings); ?> <?php echo count($bookings) === 1 ? 'booking' : 'bookings'; ?></span>
            </div>

            <?php if (!$bookings): ?>
                <div class="empty-state">
                    <div class="empty-icon" aria-hidden="true">&#128197;</div>
                    <h3>No bookings yet</h3>
                    <p>Reserve a battlestation and your reservations will appear here.</p>
                    <a class="book-btn empty-cta" href="index.php">Book a station</a>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="bookings-table">
                        <thead>
                            <tr>
                                <th>Station</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th class="actions-col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $booking): ?>
                                <?php
                                $status = $booking['status'];
                                $status_class = strtolower(preg_replace('/[^a-z]/i', '', $status));
                                $starts_in_future = strtotime($booking['date'] . ' ' . $booking['start_time']) > time();
                                $can_cancel = in_array($status, ['Confirmed', 'Pending'], true) && $starts_in_future;

                                $payment_status = $booking['payment_status'] ?? null;
                                $payment_method = $booking['payment_method'] ?? null;
                                $payment_class = $payment_status ? strtolower(preg_replace('/[^a-z]/i', '', $payment_status)) : '';
                                $is_esewa = $payment_method !== null && strtolower((string)$payment_method) === 'esewa';
                                $is_esewa_qr = $payment_method !== null && strtolower((string)$payment_method) === 'esewa qr';
                                $payment_pending = $payment_status !== null && strcasecmp((string)$payment_status, 'Pending') === 0;
                                $qr_code_submitted = $is_esewa_qr && !empty($booking['transaction_id']);
                                $payable_now = in_array($status, ['Pending', 'Confirmed'], true) && $payment_pending && $is_esewa && $starts_in_future;
                                $qr_action = in_array($status, ['Pending', 'Confirmed'], true) && $payment_pending && $is_esewa_qr && $starts_in_future;
                                // Customers simply see "eSewa"; the admin keeps the "eSewa QR" label.
                                $payment_method_label = $is_esewa_qr ? 'eSewa' : $payment_method;
                                ?>
                                <tr>
                                    <td data-label="Station"><span class="station-name"><?php echo htmlspecialchars($booking['station']); ?></span></td>
                                    <td data-label="Date"><?php echo htmlspecialchars(formatBookingDate($booking['date'])); ?></td>
                                    <td data-label="Time"><?php echo htmlspecialchars(formatBookingTime($booking['start_time']) . ' – ' . formatBookingTime($booking['end_time'])); ?></td>
                                    <td data-label="Status"><span class="status-badge <?php echo htmlspecialchars($status_class); ?>"><?php echo htmlspecialchars($status); ?></span></td>
                                    <td data-label="Payment">
                                        <?php if ($payment_status !== null && $payment_method !== null): ?>
                                            <span class="status-badge <?php echo htmlspecialchars($payment_class); ?>"><?php echo htmlspecialchars($payment_status); ?></span>
                                            <span class="payment-meta">
                                                <?php echo htmlspecialchars($payment_method_label); ?>
                                                <?php if (!empty($booking['transaction_id'])): ?>
                                                    <br>Txn: <?php echo htmlspecialchars($booking['transaction_id']); ?>
                                                    <?php if ($is_esewa_qr && $payment_pending): ?>
                                                        <br>Awaiting cafe verification
                                                    <?php endif; ?>
                                                <?php elseif ($payment_pending && $is_esewa): ?>
                                                    <br>Awaiting eSewa payment
                                                <?php elseif ($payment_pending && $is_esewa_qr): ?>
                                                    <br>Awaiting eSewa payment
                                                <?php endif; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="muted-dash">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Action" class="actions-col">
                                        <?php if ($payable_now || $qr_action || $can_cancel): ?>
                                            <div class="booking-actions">
                                                <?php if ($payable_now): ?>
                                                    <a class="pay-link-btn" href="../esewa_initiate.php?booking_id=<?php echo (int)$booking['id']; ?>">Pay with eSewa</a>
                                                <?php elseif ($qr_action): ?>
                                                    <a class="pay-link-btn" href="../esewa_qr.php?booking_id=<?php echo (int)$booking['id']; ?>"><?php echo $qr_code_submitted ? 'View eSewa Payment' : 'Pay with eSewa'; ?></a>
                                                <?php endif; ?>
                                                <?php if ($can_cancel): ?>
                                                    <form method="POST" onsubmit="return confirm('Cancel this booking?');">
                                                        <input type="hidden" name="booking_id" value="<?php echo (int)$booking['id']; ?>">
                                                        <button class="cancel-btn" type="submit">Cancel</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="muted-dash">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
