<?php
require_once 'config/koneksi.php';

if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

if (is_logged_in() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

$active_tab = (($_GET['tab'] ?? '') === 'register') ? 'register' : 'login';
$error = '';
$success = '';

mysqli_query(
    $conn,
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_lengkap VARCHAR(120) NOT NULL,
        username VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'user'
    )"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? 'login';

    if ($act === 'register') {
        $active_tab = 'register';
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($nama === '' || strlen($username) < 3 || preg_match('/\s/', $username) || strlen($password) < 6) {
            $error = 'Lengkapi semua field (username min. 3 huruf tanpa spasi, password min. 6 karakter).';
        } else {
            $cek = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ?");
            mysqli_stmt_bind_param($cek, "s", $username);
            mysqli_stmt_execute($cek);
            if (mysqli_num_rows(mysqli_stmt_get_result($cek)) > 0) {
                $error = 'Username sudah terdaftar, gunakan username lain.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'user';
                $ins = mysqli_prepare($conn, "INSERT INTO users (nama_lengkap, username, password, role) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, "ssss", $nama, $username, $hash, $role);
                if (mysqli_stmt_execute($ins)) {
                    $success = 'Akun berhasil dibuat! Silakan masuk.';
                    $active_tab = 'login';
                } else {
                    $error = 'Gagal membuat akun.';
                }
            }
        }
    } else {
        $active_tab = 'login';
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = mysqli_prepare($conn, "SELECT id, nama_lengkap, username, password, role FROM users WHERE username = ?");
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $u = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if ($u && (password_verify($password, $u['password']) || $password === $u['password'])) {
                $_SESSION['user_id'] = (int)$u['id'];
                $_SESSION['nama_lengkap'] = $u['nama_lengkap'];
                $_SESSION['username'] = $u['username'];
                $_SESSION['role'] = $u['role'] ?: 'user';
                header("Location: index.php");
                exit;
            } else {
                $error = 'Username atau password salah.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk / Daftar - Watchlist</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <main class="auth-wrapper">
        <div class="auth-card">
            <h1 class="auth-title">Watchlist &amp; Rating</h1>
            <p class="auth-subtitle">Masuk untuk menyimpan watchlist atau kelola katalog.</p>

            <div class="auth-tabs">
                <button type="button" class="auth-tab <?= $active_tab === 'login' ? 'active' : '' ?>" id="tabLoginBtn">Masuk</button>
                <button type="button" class="auth-tab <?= $active_tab === 'register' ? 'active' : '' ?>" id="tabRegisterBtn">Daftar</button>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert-box alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="alert-box alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="auth-form <?= $active_tab === 'login' ? 'active' : '' ?>" id="loginForm">
                <input type="hidden" name="act" value="login">
                <div class="form-group">
                    <label for="loginUsername">Username</label>
                    <input type="text" id="loginUsername" name="username" class="auth-input" placeholder="Masukkan username" required>
                </div>
                <div class="form-group">
                    <label for="loginPassword">Password</label>
                    <div class="password-field-wrap">
                        <input type="password" id="loginPassword" name="password" class="auth-input password-input" placeholder="Masukkan password" required>
                        <button type="button" class="toggle-password-btn" data-target="loginPassword" aria-label="Lihat password">👁</button>
                    </div>
                </div>
                <button type="submit" class="btn-auth-primary">Masuk</button>
                <p class="auth-switch-text">Belum punya akun? <button type="button" class="auth-switch-link" id="goRegisterLink">Daftar</button></p>
            </form>

            <form action="login.php" method="POST" class="auth-form <?= $active_tab === 'register' ? 'active' : '' ?>" id="registerForm">
                <input type="hidden" name="act" value="register">
                <div class="form-group">
                    <label for="regNama">Nama Lengkap</label>
                    <input type="text" id="regNama" name="nama_lengkap" class="auth-input" placeholder="Masukkan nama lengkap" required>
                </div>
                <div class="form-group">
                    <label for="regUsername">Username</label>
                    <input type="text" id="regUsername" name="username" class="auth-input" placeholder="Min. 3 karakter, tanpa spasi" required>
                </div>
                <div class="form-group">
                    <label for="regPassword">Password</label>
                    <div class="password-field-wrap">
                        <input type="password" id="regPassword" name="password" class="auth-input password-input" placeholder="Minimal 6 karakter" required>
                        <button type="button" class="toggle-password-btn" data-target="regPassword" aria-label="Lihat password">👁</button>
                    </div>
                </div>
                <button type="submit" class="btn-auth-primary">Daftar</button>
                <p class="auth-switch-text">Sudah punya akun? <button type="button" class="auth-switch-link" id="goLoginLink">Masuk</button></p>
            </form>

            <a href="index.php" class="auth-back-link">← Kembali ke Home</a>
        </div>
    </main>

    <script>
    (function() {
        var tabLogin = document.getElementById('tabLoginBtn');
        var tabReg = document.getElementById('tabRegisterBtn');
        var formLogin = document.getElementById('loginForm');
        var formReg = document.getElementById('registerForm');
        var goReg = document.getElementById('goRegisterLink');
        var goLogin = document.getElementById('goLoginLink');

        function showTab(mode) {
            var isReg = mode === 'register';
            tabLogin.classList.toggle('active', !isReg);
            tabReg.classList.toggle('active', isReg);
            formLogin.classList.toggle('active', !isReg);
            formReg.classList.toggle('active', isReg);
        }

        if (tabLogin) tabLogin.addEventListener('click', function() { showTab('login'); });
        if (tabReg) tabReg.addEventListener('click', function() { showTab('register'); });
        if (goReg) goReg.addEventListener('click', function() { showTab('register'); });
        if (goLogin) goLogin.addEventListener('click', function() { showTab('login'); });

        document.querySelectorAll('.toggle-password-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var inp = document.getElementById(btn.getAttribute('data-target'));
                if (inp) inp.type = inp.type === 'password' ? 'text' : 'password';
            });
        });
    })();
    </script>
</body>
</html>