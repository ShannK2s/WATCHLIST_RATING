<?php
require_once 'config/koneksi.php';

$status_opsi = ['Mau Ditonton', 'Sedang Ditonton', 'Sudah Selesai'];
$kategori_list = ['Semua', 'Anime', 'K-Drama', 'Horror', 'Comedy', 'Romance', 'Movie', 'Series'];
$default_poster = 'assets/posters/stranger-things.jpg';

$q = trim($_GET['q'] ?? '');
$focus = trim($_GET['focus'] ?? '');
$grup = trim($_GET['grup'] ?? '');
$profil_u = trim($_GET['profil'] ?? '');
$kat = trim($_GET['kategori'] ?? 'Semua');
$view = trim($_GET['view'] ?? 'all');

$is_admin = is_logged_in() && is_admin();
$user_name = $_SESSION['username'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);

function e($s) { return htmlspecialchars((string)$s); }
function db_all($conn, $sql, $types = '', ...$params) {
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    return mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
}
function db_run($conn, $sql, $types = '', ...$params) {
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
}
function meta_str($r) {
    return implode(' • ', array_filter([$r['kategori'] ?? '', $r['genre'] ?? '', $r['tahun_rilis'] ?? '']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_logged_in()) {
    $act = $_POST['act'] ?? '';
    $wid = (int)($_POST['wid'] ?? 0);
    $back_focus = trim($_POST['focus'] ?? '');

    if ($act === 'save_watchlist' && $wid > 0) {
        db_run($conn, "INSERT INTO user_watchlist (username, watchlist_id, status_user) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status_user=VALUES(status_user)", "sis", $user_name, $wid, $_POST['status_user'] ?? 'Mau Ditonton');
    } elseif ($act === 'remove_watchlist' && $wid > 0) {
        db_run($conn, "DELETE FROM user_watchlist WHERE username=? AND watchlist_id=?", "si", $user_name, $wid);
    } elseif ($act === 'rate_title' && $wid > 0 && $user_id > 0) {
        $nilai = (int)($_POST['rating'] ?? 0);
        if ($nilai >= 1 && $nilai <= 10) db_run($conn, "INSERT INTO user_ratings (user_id, watchlist_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating=VALUES(rating)", "iii", $user_id, $wid, $nilai);
    } elseif ($act === 'add_comment' && $wid > 0 && $user_name !== '') {
        $komen = trim($_POST['komentar'] ?? '');
        if ($komen !== '') db_run($conn, "INSERT INTO user_comments (watchlist_id, username, komentar) VALUES (?, ?, ?)", "iss", $wid, $user_name, $komen);
    } elseif ($act === 'del_comment' && ($cid = (int)($_POST['cid'] ?? 0)) > 0) {
        if ($is_admin) db_run($conn, "DELETE FROM user_comments WHERE id=?", "i", $cid);
        else db_run($conn, "DELETE FROM user_comments WHERE id=? AND username=?", "is", $cid, $user_name);
    } elseif ($act === 'update_profile' && $user_name !== '') {
        $nama_baru = trim($_POST['nama_lengkap'] ?? '');
        $bio_baru = trim($_POST['bio'] ?? '');
        $avatar = trim($_POST['old_avatar'] ?? '');
        if (!empty($_FILES['avatar_file']['name']) && $_FILES['avatar_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['avatar_file']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                if (!is_dir('assets/avatars')) mkdir('assets/avatars', 0777, true);
                $dest = 'assets/avatars/av_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $user_name) . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['avatar_file']['tmp_name'], $dest)) $avatar = $dest;
            }
        }
        if ($nama_baru !== '') {
            db_run($conn, "UPDATE users SET nama_lengkap=?, bio=?, avatar=? WHERE username=?", "ssss", $nama_baru, $bio_baru, $avatar, $user_name);
            $_SESSION['nama_lengkap'] = $nama_baru;
        }
        header("Location: watchlist.php?profil=" . urlencode($user_name));
        exit;
    }

    header("Location: watchlist.php?" . ($back_focus !== '' ? "focus=" . urlencode($back_focus) : "view=" . urlencode($view) . "&kategori=" . urlencode($kat) . ($grup !== '' ? "&grup=" . urlencode($grup) : "")));
    exit;
}

$rating_stats_map = [];
foreach (db_all($conn, "SELECT watchlist_id, ROUND(AVG(rating)) AS skor, COUNT(*) AS jumlah FROM user_ratings GROUP BY watchlist_id") as $r) {
    $rating_stats_map[(int)$r['watchlist_id']] = ['skor' => (int)$r['skor'], 'jumlah' => (int)$r['jumlah']];
}

$user_wl_map = $saved_ids = $user_ratings_map = [];
if (is_logged_in()) {
    foreach (db_all($conn, "SELECT watchlist_id, status_user FROM user_watchlist WHERE username=?", "s", $user_name) as $r) {
        $wid_i = (int)$r['watchlist_id'];
        $saved_ids[] = $wid_i;
        $user_wl_map[$wid_i] = $r['status_user'] ?: 'Mau Ditonton';
    }
    if ($user_id > 0) {
        foreach (db_all($conn, "SELECT watchlist_id, rating FROM user_ratings WHERE user_id=?", "i", $user_id) as $r) {
            $user_ratings_map[(int)$r['watchlist_id']] = (int)$r['rating'];
        }
    }
}

$profil_data = null;
$profil_list = $all_users = [];
if ($profil_u !== '') {
    $res_p = db_all($conn, "SELECT id, nama_lengkap, username, role, bio, avatar FROM users WHERE username=?", "s", $profil_u);
    $profil_data = $res_p[0] ?? null;
    if ($profil_data) {
        $profil_list = db_all($conn, "SELECT w.*, uw.status_user FROM user_watchlist uw JOIN watchlist w ON w.id=uw.watchlist_id WHERE uw.username=? ORDER BY uw.id DESC", "s", $profil_data['username']);
    }
    $all_users = db_all($conn, "SELECT nama_lengkap, username, avatar FROM users ORDER BY id DESC LIMIT 20");
}

$sql = "SELECT * FROM watchlist WHERE 1=1";
$params = [];
$types = "";
if ($focus !== '') {
    $sql .= " AND judul=?";
    $params[] = $focus;
    $types .= "s";
} else {
    if ($view === 'watchlist' && is_logged_in()) {
        if (empty($saved_ids)) $sql .= " AND 1=0";
        else {
            $sql .= " AND id IN (" . implode(',', array_fill(0, count($saved_ids), '?')) . ")";
            array_push($params, ...$saved_ids);
            $types .= str_repeat('i', count($saved_ids));
        }
    }
    if ($grup !== '') {
        $sql .= " AND grup_series=?";
        $params[] = $grup;
        $types .= "s";
    }
    if ($q !== '') {
        $sql .= " AND (LOWER(judul) LIKE LOWER(?) OR LOWER(grup_series) LIKE LOWER(?) OR LOWER(kategori) LIKE LOWER(?) OR LOWER(genre) LIKE LOWER(?) OR LOWER(ulasan) LIKE LOWER(?))";
        $lk = "%$q%";
        array_push($params, $lk, $lk, $lk, $lk, $lk);
        $types .= "sssss";
    }
    if ($kat !== '' && $kat !== 'Semua') {
        $sql .= " AND (LOWER(kategori) LIKE LOWER(?) OR LOWER(genre) LIKE LOWER(?))";
        $lk_k = "%$kat%";
        array_push($params, $lk_k, $lk_k);
        $types .= "ss";
    }
}
$sql .= ($grup !== '') ? " ORDER BY tahun_rilis ASC, id ASC" : " ORDER BY id DESC";
$items = db_all($conn, $sql, $types, ...$params);
$focused_item = ($focus !== '' && !empty($items)) ? $items[0] : null;

$album_seasons = $comments = [];
if ($focused_item) {
    $fid_c = (int)$focused_item['id'];
    $fgrup = trim((string)($focused_item['grup_series'] ?? ''));
    if ($fgrup !== '') {
        $album_seasons = db_all($conn, "SELECT id, judul, tahun_rilis, poster_url FROM watchlist WHERE grup_series=? ORDER BY tahun_rilis ASC, id ASC", "s", $fgrup);
    }
    $comments = db_all($conn, "SELECT c.id, c.username, c.komentar, c.created_at, u.nama_lengkap, u.avatar, r.rating AS user_rating FROM user_comments c LEFT JOIN users u ON u.username=c.username LEFT JOIN user_ratings r ON r.user_id=u.id AND r.watchlist_id=c.watchlist_id WHERE c.watchlist_id=? ORDER BY c.id DESC", "i", $fid_c);
}

$page_title = $profil_data ? 'Profil ' . $profil_data['nama_lengkap'] : ($focused_item ? $focused_item['judul'] : ($grup !== '' ? 'Album ' . $grup : ($view === 'watchlist' ? 'Watchlist' : 'Kategori & Katalog')));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <a href="index.php" class="brand-logo" aria-label="Home">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8H4z"/><path d="M4 11l2-5h12l2 5H4z"/><path d="M9 6l1.5 5M14 6l1.5 5"/></svg>
        </a>
        <nav class="pill-nav">
            <a href="index.php" class="nav-pill">Home</a>
            <a href="watchlist.php?view=all" class="nav-pill <?= (!$profil_data && !$focused_item && $view !== 'watchlist') ? 'active' : '' ?>">Kategori</a>
            <a href="watchlist.php?view=watchlist" class="nav-pill <?= $view === 'watchlist' ? 'active' : '' ?>">Watchlist</a>
            <button type="button" class="nav-search-trigger" id="openSearchBtn" aria-label="Cari judul">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <span>Search</span>
            </button>
            <?php if (is_logged_in()): ?>
                <a href="watchlist.php?profil=<?= urlencode($user_name) ?>" class="role-chip" style="text-decoration:none;">@<?= e($user_name) ?></a>
            <?php endif; ?>
            <a href="<?= is_logged_in() ? 'login.php?logout=1' : 'login.php' ?>" class="nav-avatar-btn" title="<?= is_logged_in() ? 'Keluar' : 'Akun' ?>" aria-label="<?= is_logged_in() ? 'Keluar' : 'Akun' ?>">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.7 0 5-2.3 5-5s-2.3-5-5-5-5 2.3-5 5 2.3 5 5 5zm0 2.5c-3.6 0-8 1.8-8 4.5V21h16v-2c0-2.7-4.4-4.5-8-4.5z"/></svg>
            </a>
        </nav>
    </header>

    <div class="quick-search-wrap" id="quickSearchWrap">
        <div class="search-modal-box">
            <form action="watchlist.php" method="GET" class="quick-search-form">
                <input type="text" name="q" id="quickSearchInput" class="quick-search-input" value="<?= e($q) ?>" placeholder="Ketik judul film, anime, atau K-drama..." autocomplete="off">
                <button type="submit" class="btn-search-go">Cari</button>
                <button type="button" class="search-close-btn" id="closeSearchBtn">ESC</button>
            </form>
            <div class="search-results-dropdown" id="searchResultsDropdown"></div>
        </div>
    </div>

    <main class="container-page" style="padding-top:105px;">
        <?php if ($profil_data):
            $is_own = is_logged_in() && ($user_name === $profil_data['username']);
            $av = $profil_data['avatar'] ?? '';
        ?>
            <div class="page-header-row">
                <div><a href="index.php" class="see-all-link">← Kembali ke Home</a><h1 style="margin-top:8px;">Profil Pengguna</h1></div>
            </div>
            <div class="card" style="flex-direction:row;flex-wrap:wrap;gap:22px;padding:22px;margin-bottom:24px;align-items:center;">
                <?php if ($av !== ''): ?>
                    <img src="<?= e($av) ?>" alt="Avatar" style="width:96px;height:96px;border-radius:50%;object-fit:cover;border:2px solid gold;">
                <?php else: ?>
                    <div style="width:96px;height:96px;border-radius:50%;background:dimgray;display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;color:white;"><?= strtoupper(substr($profil_data['username'], 0, 1)) ?></div>
                <?php endif; ?>
                <div style="flex:1;min-width:240px;">
                    <h2 style="margin:0;font-size:22px;"><?= e($profil_data['nama_lengkap']) ?></h2>
                    <p style="margin:4px 0 8px;color:gold;font-size:13px;font-weight:700;">@<?= e($profil_data['username']) ?> • <?= strtoupper(e($profil_data['role'])) ?></p>
                    <p style="margin:0;color:gainsboro;font-size:14px;"><?= e(!empty($profil_data['bio']) ? $profil_data['bio'] : 'Belum ada bio profil.') ?></p>
                </div>
            </div>

            <?php if ($is_own): ?>
                <form method="POST" enctype="multipart/form-data" class="card" style="padding:20px;gap:12px;margin-bottom:26px;">
                    <h3 style="margin:0;font-size:16px;">Edit Profil Kamu</h3>
                    <input type="hidden" name="act" value="update_profile">
                    <input type="hidden" name="old_avatar" value="<?= e($av) ?>">
                    <input type="text" name="nama_lengkap" class="filter-input" value="<?= e($profil_data['nama_lengkap']) ?>" placeholder="Nama lengkap" required>
                    <input type="text" name="bio" class="filter-input" value="<?= e($profil_data['bio'] ?? '') ?>" placeholder="Tulis bio singkat...">
                    <label style="font-size:12px;color:gainsboro;">Foto Profil (JPG/PNG/WEBP):</label>
                    <input type="file" name="avatar_file" accept="image/*" style="color:white;font-size:13px;">
                    <button type="submit" class="btn-mylist-primary" style="width:fit-content;">Simpan Profil</button>
                </form>
            <?php endif; ?>

            <?php if (!empty($all_users)): ?>
                <h3 style="margin:0 0 10px;font-size:15px;">Jelajahi Akun Lain</h3>
                <div class="category-chip-bar" style="margin-bottom:24px;">
                    <?php foreach ($all_users as $au): ?>
                        <a href="watchlist.php?profil=<?= urlencode($au['username']) ?>" class="cat-chip <?= $au['username'] === $profil_data['username'] ? 'active' : '' ?>">@<?= e($au['username']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <h3 style="margin:0 0 14px;font-size:17px;">Watchlist @<?= e($profil_data['username']) ?> (<?= count($profil_list) ?>)</h3>
            <section class="grid-watchlist">
                <?php if (empty($profil_list)): ?>
                    <p class="empty-note">Akun ini belum menambahkan judul ke watchlist.</p>
                <?php else: foreach ($profil_list as $pr): $pstat = $rating_stats_map[(int)$pr['id']] ?? null; ?>
                    <article class="card">
                        <a href="watchlist.php?focus=<?= urlencode($pr['judul']) ?>"><img src="<?= e(!empty($pr['poster_url']) ? $pr['poster_url'] : $default_poster) ?>" alt="<?= e($pr['judul']) ?>" class="card-poster"></a>
                        <div class="card-body">
                            <h2 class="card-title"><a href="watchlist.php?focus=<?= urlencode($pr['judul']) ?>" style="color:inherit;text-decoration:none;"><?= e($pr['judul']) ?></a></h2>
                            <div class="card-meta"><?= e(meta_str($pr)) ?></div>
                            <span class="badge"><?= e($pr['status_user'] ?? 'Mau Ditonton') ?></span>
                            <?php if ($pstat): ?><div class="rating-row"><span class="score-badge">★ <?= $pstat['skor'] ?>/10</span><span><?= $pstat['jumlah'] ?> rating</span></div><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; endif; ?>
            </section>

        <?php elseif ($focused_item):
            $fid = (int)$focused_item['id'];
            $fsaved = in_array($fid, $saved_ids, true);
            $fposter = !empty($focused_item['poster_url']) ? $focused_item['poster_url'] : $default_poster;
            $fstatus = $user_wl_map[$fid] ?? 'Mau Ditonton';
            $fstat = $rating_stats_map[$fid] ?? null;
            $my_rate = $user_ratings_map[$fid] ?? 0;
            $fgrup_name = trim((string)($focused_item['grup_series'] ?? ''));
        ?>
            <div class="page-header-row">
                <div>
                    <a href="index.php" class="see-all-link">← Kembali ke Home</a>
                    <h1 style="margin-top:8px;"><?= e($focused_item['judul']) ?></h1>
                    <p class="page-subtitle"><?= e(meta_str($focused_item)) ?></p>
                </div>
                <div class="header-actions">
                    <?php if ($fgrup_name !== ''): ?><a href="watchlist.php?view=all&grup=<?= urlencode($fgrup_name) ?>" class="btn-dark">Album <?= e($fgrup_name) ?></a><?php endif; ?>
                    <a href="watchlist.php?view=all" class="btn-dark">Semua Judul</a>
                    <?php if ($is_admin): ?><a href="kelola_judul.php?id=<?= $fid ?>" class="btn-edit">Edit / Hapus</a><?php endif; ?>
                </div>
            </div>

            <?php if (count($album_seasons) > 1): ?>
                <div class="card" style="padding:16px 20px;margin-bottom:20px;gap:10px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                        <strong style="font-size:14px;color:gold;">Album <?= e($fgrup_name) ?> (<?= count($album_seasons) ?> Season)</strong>
                        <a href="watchlist.php?view=all&grup=<?= urlencode($fgrup_name) ?>" class="see-all-link">Lihat Semua Season →</a>
                    </div>
                    <div class="category-chip-bar" style="margin:0;">
                        <?php foreach ($album_seasons as $sn): ?>
                            <a href="watchlist.php?focus=<?= urlencode($sn['judul']) ?>" class="cat-chip <?= ((int)$sn['id'] === $fid) ? 'active' : '' ?>"><?= e($sn['judul']) ?><?= !empty($sn['tahun_rilis']) ? ' (' . e($sn['tahun_rilis']) . ')' : '' ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card" style="flex-direction:row;flex-wrap:wrap;gap:22px;padding:22px;margin-bottom:26px;">
                <img src="<?= e($fposter) ?>" alt="<?= e($focused_item['judul']) ?>" style="width:240px;height:320px;object-fit:cover;border-radius:14px;">
                <div style="flex:1;min-width:260px;display:flex;flex-direction:column;justify-content:center;gap:14px;">
                    <div class="rating-row" style="margin:0;">
                        <?php if ($fstat): ?>
                            <span class="score-badge">★ <?= $fstat['skor'] ?>/10</span><span><?= $fstat['jumlah'] ?> rating user</span>
                        <?php else: ?><span style="font-size:12px;color:silver;">Belum ada rating user</span><?php endif; ?>
                        <?php if ($fsaved): ?><span class="badge" style="margin:0;"><?= e($fstatus) ?></span><span class="saved-pill" style="margin:0;">Di Watchlist</span><?php endif; ?>
                    </div>
                    <p class="hero-desc" style="margin:0;"><?= e(!empty($focused_item['ulasan']) ? $focused_item['ulasan'] : 'Belum ada ulasan untuk judul ini.') ?></p>
                    <?php if (is_logged_in()): ?>
                        <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <input type="hidden" name="act" value="rate_title"><input type="hidden" name="wid" value="<?= $fid ?>"><input type="hidden" name="focus" value="<?= e($focused_item['judul']) ?>">
                            <label style="font-size:12px;font-weight:700;color:gainsboro;">Rating Kamu:</label>
                            <select name="rating" class="filter-select"><option value="">Pilih 1-10</option><?php for ($n = 1; $n <= 10; $n++): ?><option value="<?= $n ?>" <?= $my_rate === $n ? 'selected' : '' ?>><?= $n ?>/10</option><?php endfor; ?></select>
                            <button type="submit" class="btn-filter-apply">Beri Rating</button>
                        </form>
                        <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <input type="hidden" name="act" value="save_watchlist"><input type="hidden" name="wid" value="<?= $fid ?>"><input type="hidden" name="focus" value="<?= e($focused_item['judul']) ?>">
                            <select name="status_user" class="filter-select"><?php foreach ($status_opsi as $so): ?><option value="<?= $so ?>" <?= $fstatus === $so ? 'selected' : '' ?>><?= $so ?></option><?php endforeach; ?></select>
                            <button type="submit" class="btn-mylist-primary"><?= $fsaved ? 'Simpan Status Watchlist' : '+ Masukkan ke Watchlist' ?></button>
                        </form>
                        <?php if ($fsaved): ?>
                            <form method="POST"><input type="hidden" name="act" value="remove_watchlist"><input type="hidden" name="wid" value="<?= $fid ?>"><input type="hidden" name="focus" value="<?= e($focused_item['judul']) ?>"><button type="submit" class="btn-dark">Hapus dari Watchlist</button></form>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="header-actions" style="margin-top:4px;"><a href="login.php" class="btn-mylist-primary">Login untuk Rating, Komentar &amp; Watchlist</a></div>
                    <?php endif; ?>
                </div>
            </div>

            <section class="card" style="padding:22px;gap:16px;">
                <h2 style="margin:0;font-size:18px;">Komentar Publik (<?= count($comments) ?>)</h2>
                <?php if (is_logged_in()): ?>
                    <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
                        <input type="hidden" name="act" value="add_comment"><input type="hidden" name="wid" value="<?= $fid ?>"><input type="hidden" name="focus" value="<?= e($focused_item['judul']) ?>">
                        <input type="text" name="komentar" class="filter-input" style="flex:1;min-width:220px;" placeholder="Tulis komentar publik sebagai @<?= e($user_name) ?>..." required>
                        <button type="submit" class="btn-mylist-primary">Kirim Komentar</button>
                    </form>
                <?php endif; ?>
                <?php if (empty($comments)): ?>
                    <p class="empty-note" style="margin:0;">Belum ada komentar. Jadilah yang pertama berkomentar!</p>
                <?php else: foreach ($comments as $c): $c_av = $c['avatar'] ?? ''; ?>
                    <div style="display:flex;gap:12px;align-items:flex-start;padding:12px;border-radius:12px;background:rgba(255,255,255,0.04);">
                        <a href="watchlist.php?profil=<?= urlencode($c['username']) ?>" style="text-decoration:none;">
                            <?php if ($c_av !== ''): ?><img src="<?= e($c_av) ?>" alt="Avatar" style="width:38px;height:38px;border-radius:50%;object-fit:cover;">
                            <?php else: ?><div style="width:38px;height:38px;border-radius:50%;background:dimgray;display:flex;align-items:center;justify-content:center;font-weight:700;color:white;"><?= strtoupper(substr($c['username'], 0, 1)) ?></div><?php endif; ?>
                        </a>
                        <div style="flex:1;">
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <a href="watchlist.php?profil=<?= urlencode($c['username']) ?>" style="color:white;font-weight:700;font-size:13px;text-decoration:none;"><?= e($c['nama_lengkap'] ?: $c['username']) ?> <span style="color:silver;font-weight:400;">@<?= e($c['username']) ?></span></a>
                                <?php if (!empty($c['user_rating'])): ?><span class="score-badge" style="font-size:11px;padding:2px 7px;">★ <?= (int)$c['user_rating'] ?>/10</span><?php endif; ?>
                                <span style="font-size:11px;color:gray;"><?= e($c['created_at']) ?></span>
                            </div>
                            <p style="margin:6px 0 0;font-size:14px;color:gainsboro;line-height:1.45;"><?= nl2br(e($c['komentar'])) ?></p>
                        </div>
                        <?php if (is_logged_in() && ($user_name === $c['username'] || $is_admin)): ?>
                            <form method="POST"><input type="hidden" name="act" value="del_comment"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="focus" value="<?= e($focused_item['judul']) ?>"><button type="submit" class="btn-dark" style="padding:4px 9px;font-size:11px;">Hapus</button></form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </section>

        <?php else: ?>
            <div class="page-header-row">
                <div>
                    <h1><?= e($grup !== '' ? 'Album: ' . $grup : ($view === 'watchlist' ? 'Watchlist Kamu' : ($kat !== 'Semua' && $kat !== '' ? $kat : 'Kategori & Katalog'))) ?></h1>
                    <p class="page-subtitle"><?= e($grup !== '' ? 'Semua season dalam satu album series (' . count($items) . ' judul).' : ($view === 'watchlist' ? 'Daftar tontonan tersimpan (' . count($saved_ids) . ' judul).' : 'Pilih kategori untuk memunculkan judul sesuai genre.')) ?></p>
                </div>
                <div class="header-actions">
                    <?php if ($grup !== ''): ?><a href="watchlist.php?view=all" class="btn-dark">Semua Judul</a><?php endif; ?>
                    <?php if (is_logged_in()): ?><a href="watchlist.php?profil=<?= urlencode($user_name) ?>" class="btn-dark">Profil Saya</a><?php endif; ?>
                    <?php if ($is_admin): ?><a href="kelola_judul.php" class="btn-add">+ Tambah Judul</a><?php endif; ?>
                </div>
            </div>

            <div class="category-chip-bar">
                <?php foreach ($kategori_list as $k): ?>
                    <a href="watchlist.php?view=<?= urlencode($view) ?>&kategori=<?= urlencode($k) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="cat-chip <?= ($grup === '' && ($kat === $k || ($k === 'Semua' && $kat === ''))) ? 'active' : '' ?>"><?= e($k) ?></a>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="watchlist.php" class="filter-bar">
                <input type="hidden" name="view" value="<?= e($view) ?>">
                <input type="text" name="q" class="filter-input" placeholder="Cari judul, genre, atau album..." value="<?= e($q) ?>">
                <select name="kategori" class="filter-select"><?php foreach ($kategori_list as $k): ?><option value="<?= $k ?>" <?= $kat === $k ? 'selected' : '' ?>><?= $k === 'Semua' ? 'Kategori: Semua' : $k ?></option><?php endforeach; ?></select>
                <button type="submit" class="btn-filter-apply">Filter</button>
                <a href="watchlist.php?view=<?= urlencode($view) ?>" class="btn-dark">Reset</a>
            </form>

            <section class="grid-watchlist">
                <?php if (empty($items)): ?>
                    <p class="empty-note">Belum ada judul di watchlist atau filter ini.</p>
                <?php else: foreach ($items as $row):
                    $id = (int)$row['id'];
                    $is_saved = in_array($id, $saved_ids, true);
                    $st_pilihan = $user_wl_map[$id] ?? 'Mau Ditonton';
                    $my_rate = $user_ratings_map[$id] ?? 0;
                    $r_stat = $rating_stats_map[$id] ?? null;
                    $row_grup = trim((string)($row['grup_series'] ?? ''));
                ?>
                    <article class="card">
                        <a href="watchlist.php?focus=<?= urlencode($row['judul']) ?>"><img src="<?= e(!empty($row['poster_url']) ? $row['poster_url'] : $default_poster) ?>" alt="<?= e($row['judul']) ?>" class="card-poster"></a>
                        <div class="card-body">
                            <h2 class="card-title"><a href="watchlist.php?focus=<?= urlencode($row['judul']) ?>" style="color:inherit;text-decoration:none;"><?= e($row['judul']) ?></a></h2>
                            <div class="card-meta"><?= e(meta_str($row)) ?></div>
                            <?php if ($row_grup !== ''): ?><a href="watchlist.php?view=all&grup=<?= urlencode($row_grup) ?>" class="saved-pill" style="text-decoration:none;display:inline-block;margin-bottom:4px;">Album: <?= e($row_grup) ?></a><?php endif; ?>
                            <?php if ($is_saved): ?><span class="badge"><?= e($st_pilihan) ?></span><span class="saved-pill">Di Watchlist</span><?php endif; ?>
                            <div class="rating-row">
                                <?php if ($r_stat): ?><span class="score-badge"><?= $r_stat['skor'] ?>/10</span><span>Skor User (<?= $r_stat['jumlah'] ?>)</span>
                                <?php else: ?><span style="font-size:12px;color:silver;">Belum ada rating</span><?php endif; ?>
                            </div>
                            <?php if (!empty($row['ulasan'])): ?><div class="card-ulasan"><?= e($row['ulasan']) ?></div><?php endif; ?>
                        </div>
                        <div class="card-actions" style="flex-direction:column;">
                            <?php if (is_logged_in()): ?>
                                <form method="POST" style="display:flex;gap:6px;width:100%;">
                                    <input type="hidden" name="act" value="rate_title"><input type="hidden" name="wid" value="<?= $id ?>">
                                    <select name="rating" class="filter-select" style="padding:7px 8px;font-size:12px;"><option value="">Rating</option><?php for ($n = 1; $n <= 10; $n++): ?><option value="<?= $n ?>" <?= $my_rate === $n ? 'selected' : '' ?>><?= $n ?>/10</option><?php endfor; ?></select>
                                    <button type="submit" class="btn-filter-apply" style="flex:1;">Beri Rating</button>
                                </form>
                                <form method="POST" style="display:flex;gap:6px;width:100%;">
                                    <input type="hidden" name="act" value="save_watchlist"><input type="hidden" name="wid" value="<?= $id ?>">
                                    <select name="status_user" class="filter-select" style="padding:7px 8px;font-size:12px;"><?php foreach ($status_opsi as $so): ?><option value="<?= $so ?>" <?= $st_pilihan === $so ? 'selected' : '' ?>><?= $so ?></option><?php endforeach; ?></select>
                                    <button type="submit" class="btn-save-list" style="flex:1;"><?= $is_saved ? 'Ubah Status' : '+ Watchlist' ?></button>
                                </form>
                                <?php if ($is_saved): ?>
                                    <form method="POST" class="delete-form"><input type="hidden" name="act" value="remove_watchlist"><input type="hidden" name="wid" value="<?= $id ?>"><button type="submit" class="btn-dark">Hapus Watchlist</button></form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($is_admin): ?>
                                <div style="display:flex;gap:8px;width:100%;">
                                    <a href="kelola_judul.php?id=<?= $id ?>" class="btn-edit" style="flex:1;text-align:center;">Edit</a>
                                    <form method="POST" action="kelola_judul.php" class="delete-form"><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button type="submit" class="btn-delete">Hapus</button></form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <script src="assets/js/script.js"></script>
</body>
</html>