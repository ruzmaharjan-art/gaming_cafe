<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../index.php');
    exit();
}
include '../db.php';
require_once __DIR__ . '/account_helpers.php';

$customer = findCustomer($conn, $_SESSION['user'] ?? '') ?? ['name' => $_SESSION['user'] ?? 'Player', 'tier' => 'Standard', 'profile_image' => null];
$message = '';
$message_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = mysqli_prepare($conn, 'SELECT password FROM users WHERE id=? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$user || $current !== $user['password']) {
        $message = 'Current password is incorrect.';
        $message_type = 'error';
    } elseif (strlen($new) < 6) {
        $message = 'New password must be at least 6 characters.';
        $message_type = 'error';
    } elseif ($new !== $confirm) {
        $message = 'Passwords do not match.';
        $message_type = 'error';
    } else {
        $update = mysqli_prepare($conn, 'UPDATE users SET password=? WHERE id=?');
        mysqli_stmt_bind_param($update, 'si', $new, $_SESSION['user_id']);
        if (mysqli_stmt_execute($update)) {
            $message = 'Password changed successfully.';
        } else {
            $message = 'Password change failed.';
            $message_type = 'error';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Settings | GamingZone</title>
    <link rel="stylesheet" href="style.css?v=20261223-5">
</head>
<body>
    <div class="top-accent"></div>
    <?php renderAccountTopbar($customer, 'settings'); ?>
    <main class="account-page">
        <div class="account-header">
            <div>
                <span class="account-eyebrow">Customer Account</span>
                <h1>Settings</h1>
                <p class="account-subtitle">Manage your account security and password.</p>
            </div>
            <a class="back-btn" href="index.php"><span aria-hidden="true">&#8592;</span> Back to account</a>
        </div>

        <?php if ($message !== ''): ?>
            <div class="account-alert <?php echo $message_type === 'error' ? 'error' : 'success'; ?>" role="status">
                <span class="alert-icon" aria-hidden="true"><?php echo $message_type === 'error' ? '!' : '&#10003;'; ?></span>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <section class="account-card settings-card">
            <div class="account-card-head">
                <div>
                    <h2>Change Password</h2>
                    <p class="card-subtitle">Use at least 6 characters to keep your account secure.</p>
                </div>
                <span class="security-badge"><span aria-hidden="true">&#128274;</span> Secure</span>
            </div>

            <form class="password-form" method="POST">
                <div class="password-field">
                    <label for="current_password">Current password</label>
                    <div class="password-input-wrap">
                        <input id="current_password" name="current_password" type="password" placeholder="Enter current password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" data-target="current_password" aria-label="Show current password">Show</button>
                    </div>
                </div>

                <div class="password-grid">
                    <div class="password-field">
                        <label for="new_password">New password</label>
                        <div class="password-input-wrap">
                            <input id="new_password" name="new_password" type="password" placeholder="At least 6 characters" minlength="6" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-target="new_password" aria-label="Show new password">Show</button>
                        </div>
                    </div>
                    <div class="password-field">
                        <label for="confirm_password">Confirm new password</label>
                        <div class="password-input-wrap">
                            <input id="confirm_password" name="confirm_password" type="password" placeholder="Re-enter new password" minlength="6" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show confirm new password">Show</button>
                        </div>
                    </div>
                </div>

                <div class="password-actions">
                    <button class="book-btn" type="submit">Update Password</button>
                    <a class="text-link" href="index.php">Cancel</a>
                </div>
            </form>
        </section>
    </main>

    <script>
        document.querySelectorAll('.password-toggle').forEach(function (button) {
            button.addEventListener('click', function () {
                var input = document.getElementById(button.dataset.target);
                if (!input) return;
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.textContent = show ? 'Hide' : 'Show';
                var label = input.labels && input.labels[0] ? input.labels[0].textContent.toLowerCase() : 'password';
                button.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + label);
            });
        });
    </script>
</body>
</html>
