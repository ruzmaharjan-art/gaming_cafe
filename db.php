<?php
// Keep server-side dates/times in sync with real local time used by the app.
date_default_timezone_set('Asia/Kathmandu');

$host = "localhost";
$user = "root";
$pass = "";
$db   = "gaming_cafe_db";


$conn = mysqli_connect($host, $user, $pass, $db) or die("Database Connection Failed!");
?>