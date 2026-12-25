<?php
session_start();
include 'db.php';

if (isset($_POST['login_btn'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = mysqli_prepare($conn, "SELECT id, username, password, role FROM users WHERE username = ? AND password = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ss', $username, $password);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    if ($row) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $row['id'];
        $_SESSION['user']    = $row['username'];
        $_SESSION['role']    = $row['role'];

        if ($row['role'] == 'admin') {
            header("Location: Admin/index.php");
        } else {
            header("Location: Customer/index.php");
        }
    } else {
        header("Location: index.php?error=Invalid username or password");
    }
} else {
    header("Location: index.php");
}
?>