<?php
session_start();

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_watchlist_rating";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

function is_admin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}
?>
