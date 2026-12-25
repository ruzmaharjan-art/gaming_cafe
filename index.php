<?php
session_start();
include 'db.php';


if(isset($_SESSION['user_id'])){
  if($_SESSION['role']=='admin'){
    header("Location: admin/index.php");
  }else{
    header("Location: customer/index.php");
  }
  exit();
}

$login_message = $_GET['success'] ?? $_GET['error'] ?? '';
$login_message_class = isset($_GET['success']) ? ' success' : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Gaming Zone Login</title>
  <link rel="stylesheet" href="style.css?v=20261223-3">
</head>
<body>
  <main class="login-page">
    <section class="welcome">
      <div class="welcome__content">
        <h1>Welcome to<br>Gaming Zone</h1>
        <p>
          Embrace the way of the blade and the spirit of the unseen. Unlock
          exclusive content, connect with fellow warriors, and track your path
          to mastery. Begin your journey here.
        </p>
      </div>
    </section>

    <section class="panel-wrap" aria-label="Sign in form">
      <form class="login-card" id="loginForm" action="login.php" method="POST" novalidate>
        <div class="brand">
          <div class="brand__mark" aria-hidden="true">
            <span></span>
            <span></span>
            <span></span>
            <span></span>
          </div>
          <p>Shadow Faith</p>
          <h2>Gaming Zone</h2>
          <span>Access Your Journey</span>
        </div>

        <label class="field">
          <span class="field__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false">
              <path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-4.42 0-8 2.02-8 4.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5C20 16.02 16.42 14 12 14Z"/>
            </svg>
          </span>
          <input type="text" id="username" name="username" placeholder="Email / username" autocomplete="username" required>
        </label>

        <label class="field">
          <span class="field__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false">
              <path d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2Zm-7-2a2 2 0 0 1 4 0v2h-4Zm3 8.72V17a1 1 0 0 1-2 0v-1.28a2 2 0 1 1 2 0Z"/>
            </svg>
          </span>
          <input type="password" id="password" name="password" placeholder="Password" autocomplete="current-password" required minlength="6">
          <button class="toggle-password" type="button" aria-label="Show password">Show</button>
        </label>

        <div class="form-row">
          <label class="remember">
            <input type="checkbox" name="remember">
            <span>Remember Me</span>
          </label>
          <span aria-disabled="true">Forgot Password?</span>
        </div>

        <p class="message<?php echo $login_message_class; ?>" id="message" role="status" aria-live="polite"><?php echo htmlspecialchars($login_message); ?></p>

        <button class="signin" type="submit" name="login_btn">Sign In</button>

        <p class="signup">Don&apos;t have an account?</p>
        <a class="signup-btn" href="signup.php">Sign Up</a>
      </form>
    </section>
  </main>

  <script src="script.js"></script>
</body>
</html>
