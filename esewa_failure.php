<?php
/**
 * eSewa ePay v2 failure / cancel callback.
 * Only a properly signed eSewa response is allowed to release seats: marks an
 * unpaid payment as Failed and cancels any linked pending bookings.
 */
include 'db.php';
require __DIR__ . '/esewa_config.php';
require __DIR__ . '/esewa_result.php';
ensurePaymentSchema($conn);

header('Cache-Control: no-store, no-cache, must-revalidate');
$config = esewaConfig();

$rawData = isset($_GET['data']) && is_string($_GET['data']) ? $_GET['data'] : '';
$data = esewaDecodeCallbackData($rawData);
$uuid = is_array($data) ? trim((string)($data['transaction_uuid'] ?? '')) : '';
$payment = $uuid !== '' ? esewaFindPaymentByUuid($conn, $uuid) : null;

$bookAgain = ['label' => 'Try booking again', 'href' => 'Customer/index.php'];
$viewBookings = ['label' => 'View My Bookings', 'href' => 'Customer/bookings.php'];

$signatureValid = is_array($data) && esewaVerifyCallbackData($data, $config['secret_key']);
$productValid = $signatureValid
    && (!isset($data['product_code']) || (string)$data['product_code'] === (string)$config['product_code']);
$amountValid = $signatureValid
    && (!$payment || !isset($data['total_amount']) || abs((float)$data['total_amount'] - (float)$payment['amount']) <= 0.009);
$trusted = $signatureValid && $productValid && $amountValid;

$details = [];

// Some eSewa flows can land here with a valid COMPLETE payload; hand it to the
// success handler so the payment is still recorded correctly.
if ($trusted && $payment && strtoupper(trim((string)($data['status'] ?? ''))) === 'COMPLETE') {
    header('Location: esewa_success.php?data=' . rawurlencode($rawData));
    exit();
}

if ($trusted && $payment) {
    $details['Invoice'] = $payment['inv'];
    $details['Amount'] = 'NRS ' . number_format((float)$payment['amount'], 2);

    if (strcasecmp((string)$payment['status'], 'Paid') === 0) {
        $details['Payment status'] = 'Already paid';
        renderEsewaResult([
            'title' => 'Payment already complete | GamingZone',
            'tone' => 'warn',
            'badge' => 'eSewa Payment',
            'heading' => 'This payment is already complete',
            'lead' => 'eSewa returned a cancellation, but our records already show this payment as paid. No changes were made.',
            'details' => $details,
            'notice' => 'If you need help with this booking, contact the cafe counter with the invoice number above.',
            'primary' => $viewBookings,
            'secondary' => $bookAgain,
        ]);
        exit();
    }

    $paymentId = (int)$payment['id'];
    mysqli_begin_transaction($conn);
    $updatePayment = mysqli_prepare($conn, "UPDATE payments SET status = 'Failed' WHERE id = ? AND status <> 'Paid'");
    mysqli_stmt_bind_param($updatePayment, 'i', $paymentId);
    mysqli_stmt_execute($updatePayment);
    $cancelBookings = mysqli_prepare($conn, "UPDATE bookings SET status = 'Cancelled' WHERE payment_id = ? AND status = 'Pending'");
    mysqli_stmt_bind_param($cancelBookings, 'i', $paymentId);
    mysqli_stmt_execute($cancelBookings);
    if (!mysqli_commit($conn)) {
        mysqli_rollback($conn);
        renderEsewaResult([
            'title' => 'Payment not completed | GamingZone',
            'tone' => 'error',
            'badge' => 'eSewa Payment',
            'heading' => 'Payment was not completed',
            'lead' => 'We could not update your booking automatically. Please check My Bookings or ask the cafe counter for help.',
            'details' => $details,
            'primary' => $viewBookings,
            'secondary' => $bookAgain,
        ]);
        exit();
    }

    $details['Payment status'] = 'Not completed';

    renderEsewaResult([
        'title' => 'Payment not completed | GamingZone',
        'tone' => 'error',
        'badge' => 'eSewa Payment',
        'heading' => 'Payment was not completed',
        'lead' => 'Your eSewa payment was cancelled or did not go through, so no amount was charged. Any seats held for this checkout have been released.',
        'details' => $details,
        'notice' => 'You can book again anytime. If money was unexpectedly deducted from your eSewa wallet, contact the cafe counter with your transaction details.',
        'primary' => $bookAgain,
        'secondary' => $viewBookings,
    ]);
    exit();
}

if ($payment) {
    $details['Invoice'] = $payment['inv'];
    $details['Amount'] = 'NRS ' . number_format((float)$payment['amount'], 2);
    $details['Payment status'] = (string)$payment['status'];

    renderEsewaResult([
        'title' => 'Payment response not verified | GamingZone',
        'tone' => 'warn',
        'badge' => 'eSewa Payment',
        'heading' => 'We could not verify the eSewa response',
        'lead' => 'The cancellation response was incomplete or failed its security check, so your booking was not changed automatically.',
        'details' => $details,
        'notice' => 'If you cancelled at eSewa, open My Bookings to cancel the unpaid booking yourself. If money was deducted, contact the cafe counter before paying again.',
        'primary' => $viewBookings,
        'secondary' => $bookAgain,
    ]);
    exit();
}

renderEsewaResult([
    'title' => 'Payment not completed | GamingZone',
    'tone' => 'error',
    'badge' => 'eSewa Payment',
    'heading' => 'Payment was not completed',
    'lead' => 'Your eSewa payment was cancelled or did not go through, so no amount was charged.',
    'notice' => 'You can return to My Bookings to check your reservation or book again.',
    'primary' => $bookAgain,
    'secondary' => $viewBookings,
]);
