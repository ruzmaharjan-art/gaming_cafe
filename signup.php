<?php
session_start();
include 'db.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'Admin/index.php' : 'Customer/index.php'));
    exit();
}

$error = '';
$name = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || $email === '' || $phone === '' || $password === '' || $confirm === '') {
        $error = 'All fields are required.';
    } elseif (mb_strlen($name) < 2) {
        $error = 'Please enter your full name.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address (for example: name@example.com).';
    } elseif (!preg_match('/^\d{10}$/', $phone)) {
        $error = 'Phone number must be exactly 10 digits.';
    } elseif (strlen($password) < 6) {
        $error = 'Create a password with at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match. Please re-type the same password.';
    } else {
        // The email is used as the login username for new accounts.
        $user_check = mysqli_prepare($conn, 'SELECT id FROM users WHERE username = ? LIMIT 1');
        mysqli_stmt_bind_param($user_check, 's', $email);
        mysqli_stmt_execute($user_check);
        $user_exists = mysqli_stmt_get_result($user_check)->fetch_assoc();

        $email_check = mysqli_prepare($conn, 'SELECT id FROM customers WHERE email = ? OR username = ? LIMIT 1');
        mysqli_stmt_bind_param($email_check, 'ss', $email, $email);
        mysqli_stmt_execute($email_check);
        $email_exists = mysqli_stmt_get_result($email_check)->fetch_assoc();

        if ($user_exists || $email_exists) {
            $error = 'This email is already registered. Please sign in instead.';
        } else {
            mysqli_begin_transaction($conn);
            $user_stmt = mysqli_prepare($conn, "INSERT INTO users (username, password, role) VALUES (?, ?, 'customer')");
            mysqli_stmt_bind_param($user_stmt, 'ss', $email, $password);
            $customer_stmt = mysqli_prepare($conn, "INSERT INTO customers (name, email, username, phone, tier, balance) VALUES (?, ?, ?, ?, 'Standard', 0)");
            mysqli_stmt_bind_param($customer_stmt, 'ssss', $name, $email, $email, $phone);

            if (mysqli_stmt_execute($user_stmt) && mysqli_stmt_execute($customer_stmt) && mysqli_commit($conn)) {
                header('Location: index.php?success=' . urlencode('Account created successfully. Please sign in.'));
                exit();
            }
            mysqli_rollback($conn);
            $error = 'Account could not be created. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | Gaming Zone</title>
    <link rel="stylesheet" href="style.css?v=20261223-3">
</head>
<body>
    <main class="login-page signup-page">
        <section class="welcome">
            <div class="welcome__content">
                <h1>Join<br>Gaming Zone</h1>
                <p>
                    Create your player account, reserve your battlestation, and
                    keep every session, booking, and payment in one place.
                </p>
            </div>
        </section>

        <section class="panel-wrap" aria-label="Sign up form">
            <form class="login-card signup-card" id="signupForm" action="signup.php" method="POST" novalidate>
                <div class="brand">
                    <div class="brand__mark" aria-hidden="true">
                        <span></span>
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                    <p>Shadow Faith</p>
                    <h2>Gaming Zone</h2>
                    <span>Create Your Account</span>
                </div>

                <div class="form-alert" id="formAlert" role="alert"<?php echo $error === '' ? ' hidden' : ''; ?>>
                    <span class="form-alert__icon" aria-hidden="true">!</span>
                    <span id="formAlertText"><?php echo htmlspecialchars($error); ?></span>
                </div>

                <div class="field-group">
                    <label class="field">
                        <span class="field__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-4.42 0-8 2.02-8 4.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5C20 16.02 16.42 14 12 14Z"/>
                            </svg>
                        </span>
                        <input type="text" id="name" name="name" placeholder="Full name" autocomplete="name" value="<?php echo htmlspecialchars($name); ?>" required>
                    </label>
                    <small class="field-error" id="nameError" aria-live="polite"></small>
                </div>

                <div class="field-group">
                    <label class="field">
                        <span class="field__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 4-8 5-8-5V6l8 5 8-5Z"/>
                            </svg>
                        </span>
                        <input type="email" id="email" name="email" placeholder="Email address" autocomplete="email" inputmode="email" value="<?php echo htmlspecialchars($email); ?>" required>
                    </label>
                    <small class="field-error" id="emailError" aria-live="polite"></small>
                </div>

                <div class="field-group">
                    <label class="field">
                        <span class="field__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24 11.36 11.36 0 0 0 3.58.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.58a1 1 0 0 1-.25 1.01Z"/>
                            </svg>
                        </span>
                        <input type="tel" id="phone" name="phone" placeholder="Phone number (10 digits)" inputmode="numeric" maxlength="10" minlength="10" pattern="[0-9]{10}" title="Enter exactly 10 digits" autocomplete="tel" value="<?php echo htmlspecialchars($phone); ?>" required oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
                    </label>
                    <small class="field-error" id="phoneError" aria-live="polite"></small>
                </div>

                <div class="field-group">
                    <label class="field">
                        <span class="field__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2Zm-7-2a2 2 0 0 1 4 0v2h-4Zm3 8.72V17a1 1 0 0 1-2 0v-1.28a2 2 0 1 1 2 0Z"/>
                            </svg>
                        </span>
                        <input type="password" id="signupPassword" name="password" placeholder="Create your password" autocomplete="new-password" minlength="6" required>
                        <button class="toggle-password" type="button" data-target="signupPassword" aria-label="Show password">Show</button>
                    </label>
                    <small class="field-error" id="passwordError" aria-live="polite"></small>
                </div>

                <div class="field-group">
                    <label class="field">
                        <span class="field__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2Zm-7-2a2 2 0 0 1 4 0v2h-4Zm3 8.72V17a1 1 0 0 1-2 0v-1.28a2 2 0 1 1 2 0Z"/>
                            </svg>
                        </span>
                        <input type="password" id="confirmPassword" name="confirm_password" placeholder="Confirm your password" autocomplete="new-password" minlength="6" required>
                        <button class="toggle-password" type="button" data-target="confirmPassword" aria-label="Show confirm password">Show</button>
                    </label>
                    <small class="field-error" id="confirmPasswordError" aria-live="polite"></small>
                </div>

                <button class="signin" type="submit">Sign Up</button>

                <p class="signup">Already have an account?</p>
                <a class="signup-btn" href="index.php">Sign In</a>
            </form>
        </section>
    </main>

    <script src="signup.js?v=20261223-1"></script>
</body>
</html>
