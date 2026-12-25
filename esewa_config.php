<?php
/**
 * eSewa ePay v2 configuration and shared helpers.
 *
 * TEST mode uses eSewa's public sandbox credentials. No real money moves in
 * test mode, so it is safe for local development and demonstrations.
 *
 * To accept live payments later:
 *   1. Register as an eSewa merchant and complete KYC.
 *   2. Set ESEWA_MODE to 'live'.
 *   3. Fill in ESEWA_LIVE_PRODUCT_CODE and ESEWA_LIVE_SECRET_KEY below.
 *   4. Serve the site over HTTPS (live eSewa requires HTTPS callback URLs).
 */

define('ESEWA_MODE', 'test');
define('ESEWA_LIVE_PRODUCT_CODE', '');
define('ESEWA_LIVE_SECRET_KEY', '');

function esewaConfig(): array
{
    if (ESEWA_MODE === 'live') {
        return [
            'mode' => 'live',
            'product_code' => ESEWA_LIVE_PRODUCT_CODE,
            'secret_key' => ESEWA_LIVE_SECRET_KEY,
            'form_url' => 'https://epay.esewa.com.np/api/epay/main/v2/form',
        ];
    }

    return [
        'mode' => 'test',
        'product_code' => 'EPAYTEST',
        'secret_key' => '8gBm/:&EnhH.1/q',
        'form_url' => 'https://rc-epay.esewa.com.np/api/epay/main/v2/form',
    ];
}

/**
 * Absolute base URL of this installation, e.g. http://localhost/gaming_cafe/
 */
function esewaAppBaseUrl(): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir, '/');
    return $scheme . '://' . $host . $dir . '/';
}

function esewaSign(string $message, string $secretKey): string
{
    return base64_encode(hash_hmac('sha256', $message, $secretKey, true));
}

/**
 * Build the signed ePay v2 form fields for a pending payment row.
 */
function esewaBuildFormFields(array $payment): array
{
    $config = esewaConfig();
    $total = number_format((float)$payment['amount'], 2, '.', '');
    $uuid = (string)$payment['transaction_uuid'];
    $productCode = (string)$config['product_code'];
    $signedFieldNames = 'total_amount,transaction_uuid,product_code';
    $message = 'total_amount=' . $total . ',transaction_uuid=' . $uuid . ',product_code=' . $productCode;

    return [
        'amount' => $total,
        'tax_amount' => '0',
        'total_amount' => $total,
        'transaction_uuid' => $uuid,
        'product_code' => $productCode,
        'product_service_charge' => '0',
        'product_delivery_charge' => '0',
        'success_url' => esewaAppBaseUrl() . 'esewa_success.php',
        'failure_url' => esewaAppBaseUrl() . 'esewa_failure.php',
        'signed_field_names' => $signedFieldNames,
        'signature' => esewaSign($message, $config['secret_key']),
    ];
}

/**
 * eSewa returns a base64 encoded JSON payload in the "data" query parameter.
 */
function esewaDecodeCallbackData($encoded): ?array
{
    if (!is_string($encoded) || trim($encoded) === '') {
        return null;
    }
    // PHP turns an unescaped "+" into a space, so restore it before decoding.
    $normalized = str_replace(' ', '+', trim($encoded));
    $decoded = base64_decode($normalized, true);
    if ($decoded === false) {
        $decoded = base64_decode($normalized);
    }
    if ($decoded === false) {
        return null;
    }
    $data = json_decode($decoded, true);
    return is_array($data) ? $data : null;
}

/**
 * Verify the HMAC-SHA256 signature on an eSewa callback payload.
 */
function esewaVerifyCallbackData(array $data, string $secretKey): bool
{
    $signedFieldNames = isset($data['signed_field_names']) ? trim((string)$data['signed_field_names']) : '';
    $providedSignature = isset($data['signature']) ? trim((string)$data['signature']) : '';
    if ($signedFieldNames === '' || $providedSignature === '') {
        return false;
    }

    $parts = [];
    foreach (explode(',', $signedFieldNames) as $field) {
        $field = trim($field);
        if ($field === '') {
            continue;
        }
        if (!array_key_exists($field, $data)) {
            return false;
        }
        $value = is_scalar($data[$field]) ? (string)$data[$field] : '';
        $parts[] = $field . '=' . $value;
    }

    $expected = esewaSign(implode(',', $parts), $secretKey);
    return hash_equals($expected, $providedSignature);
}

function esewaFindPaymentByUuid(mysqli $conn, string $uuid): ?array
{
    if ($uuid === '') {
        return null;
    }
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id, inv, customer, amount, method, status, gateway, transaction_uuid, transaction_id, paid_at
         FROM payments WHERE transaction_uuid = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, 's', $uuid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * Make sure older databases get the extra eSewa payment columns automatically.
 */
function ensurePaymentSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $desired = [
        'bookings' => [
            'payment_id' => 'ALTER TABLE `bookings` ADD COLUMN `payment_id` INT NULL DEFAULT NULL',
        ],
        'payments' => [
            'gateway' => 'ALTER TABLE `payments` ADD COLUMN `gateway` VARCHAR(20) NULL DEFAULT NULL AFTER `method`',
            'transaction_uuid' => 'ALTER TABLE `payments` ADD COLUMN `transaction_uuid` VARCHAR(100) NULL DEFAULT NULL AFTER `gateway`',
            'transaction_id' => 'ALTER TABLE `payments` ADD COLUMN `transaction_id` VARCHAR(100) NULL DEFAULT NULL AFTER `transaction_uuid`',
            'paid_at' => 'ALTER TABLE `payments` ADD COLUMN `paid_at` DATETIME NULL DEFAULT NULL AFTER `transaction_id`',
        ],
    ];

    foreach ($desired as $table => $columns) {
        $result = @mysqli_query($conn, "SHOW COLUMNS FROM `$table`");
        if (!$result) {
            continue;
        }
        $existing = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $existing[$row['Field']] = true;
        }
        mysqli_free_result($result);
        foreach ($columns as $column => $sql) {
            if (!isset($existing[$column])) {
                @mysqli_query($conn, $sql);
            }
        }
    }
}
