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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_logged_in()) {
    $act = $_POST['act'] ?? '';
    $wid = (int)($_POST['wid'] ?? 0);
    $back_focus = trim($_POST['focus'] ?? '');

    if ($act === 'save_watchlist' && $wid > 0) {
        $st = $_POST['status_user'] ?? 'Mau Ditonton';
        $up = mysqli_prepare($conn, "INSERT INTO user_watchlist (username, watchlist_id, status_user) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status_user = VALUES(status_user)");
        mysqli_stmt_bind_param($up, "sis", $user_name, $wid, $st);
        mysqli_stmt_execute($up);
    }

    if ($act === 'remove_watchlist' && $wid > 0) {
        $del = mysqli_prepare($conn, "DELETE FROM user_watchlist WHERE username=? AND watchlist_id=?");
        mysqli_stmt_bind_param($del, "si", $user_name, $wid);
        mysqli_stmt_execute($del);
    }

    if ($act === 'rate_title' && $wid > 0 && $user_id > 0) {
        $nilai = (int)($_POST['rating'] ?? 0);
        if ($nilai >= 1 && $nilai <= 10) {
            $up = mysqli_prepare($conn, "INSERT INTO user_ratings (user_id, watchlist_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating)");
            mysqli_stmt_bind_param($up, "iii", $user_id, $wid, $nilai);
            mysqli_stmt_execute($up);
        }
    }

    if ($act === 'add_comment' && $wid > 0 && $user_name !== '') {
        $komen = trim($_POST['komentar'] ?? '');
        if ($komen !== '') {
            $ins = mysqli_prepare($conn, "INSERT INTO user_comments (watchlist_id, username, komentar) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($ins, "iss", $wid, $user_name, $komen);
            mysqli_stmt_execute($ins);
        }
    }

    if ($act === 'del_comment') {
        $cid = (int)($_POST['cid'] ?? 0);
        if ($cid > 0) {
            $dc = $is_admin
                ? mysqli_prepare($conn, "DELETE FROM user_comments WHERE id=?")
                : mysqli_prepare($conn, "DELETE FROM user_comments WHERE id=? AND username=?");
            if ($is_admin) mysqli_stmt_bind_param($dc, "i", $cid);
            else mysqli_stmt_bind_param($dc, "is", $cid, $user_name);
            mysqli_stmt_execute($dc);
        }
    }

    if ($act === 'update_profile' && $user_name !== '') {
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
            $up_u = mysqli_prepare($conn, "UPDATE users SET nama_lengkap=?, bio=?, avatar=? WHERE username=?");
            mysqli_stmt_bind_param($up_u, "ssss", $nama_baru, $bio_baru, $avatar, $user_name);
            mysqli_stmt_execute($up_u);
            $_SESSION['nama_lengkap'] = $nama_baru;
        }
        header("Location: watchlist.php?profil=" . urlencode($user_name));
        exit;
    }

    if ($back_focus !== '') header("Location: watchlist.php?focus=" . urlencode($back_focus));
    else header("Location: watchlist.php?view=" . urlencode($view) . "&kategori=" . urlencode($kat) . ($grup !== '' ? "&grup=" . urlencode($grup) : ""));
    exit;
}

$rating_stats_map = [];
$rs = mysqli_query($conn, "SELECT watchlist_id, ROUND(AVG(rating)) AS skor_rata, COUNT(*) AS total_suara FROM user_ratings GROUP BY watchlist_id");
if ($rs) while ($r = mysqli_fetch_assoc($rs)) $rating_stats_map[(int)$r['watchlist_id']] = ['skor' => (int)$r['skor_rata'], 'jumlah' => (int)$r['total_suara']];

$user_wl_map = [];
$saved_ids = [];
$user_ratings_map = [];
if (is_logged_in()) {
    $st = mysqli_prepare($conn, "SELECT watchlist_id, status_user FROM user_watchlist WHERE username=?");
    mysqli_stmt_bind_param($st, "s", $user_name);
    mysqli_stmt_execute($st);
    $res_wl = mysqli_stmt_get_result($st);
    while ($r = mysqli_fetch_assoc($res_wl)) {
        $wid_i = (int)$r['watchlist_id'];
        $saved_ids[] = $wid_i;
        $user_wl_map[$wid_i] = $r['status_user'] ?: 'Mau Ditonton';
    }
    if ($user_id > 0) {
        $rt = mysqli_prepare($conn, "SELECT watchlist_id, rating FROM user_ratings WHERE user_id=?");
        mysqli_stmt_bind_param($rt, "i", $user_id);
        mysqli_stmt_execute($rt);
        $res_rt = mysqli_stmt_get_result($rt);
        while ($r = mysqli_fetch_assoc($res_rt)) $user_ratings_map[(int)$r['watchlist_id']] = (int)$r['rating'];
    }
}

$profil_data = null;
$profil_list = [];
$all_users = [];
if ($profil_u !== '') {
    $pu = mysqli_prepare($conn, "SELECT id, nama_lengkap, username, role, bio, avatar FROM users WHERE username=?");
    mysqli_stmt_bind_param($pu, "s", $profil_u);
    mysqli_stmt_execute($pu);
    $profil_data = mysqli_fetch_assoc(mysqli_stmt_get_result($pu));
    if ($profil_data) {
        $pl = mysqli_prepare($conn, "SELECT w.*, uw.status_user FROM user_watchlist uw JOIN watchlist w ON w.id = uw.watchlist_id WHERE uw.username=? ORDER BY uw.id DESC");
        mysqli_stmt_bind_param($pl, "s", $profil_data['username']);
        mysqli_stmt_execute($pl);
        $profil_list = mysqli_fetch_all(mysqli_stmt_get_result($pl), MYSQLI_ASSOC);
    }
    $au = mysqli_query($conn, "SELECT nama_lengkap, username, avatar FROM users ORDER BY id DESC LIMIT 20");
    if ($au) $all_users = mysqli_fetch_all($au, MYSQLI_ASSOC);
}

$sql = "SELECT * FROM watchlist WHERE 1=1";
$params = [];
$types = "";
if ($focus !== '') {
    $sql .= " AND judul = ?";
    $params[] = $focus;
    $types .= "s";
} else {
    if ($view === 'watchlist' && is_logged_in()) {
        if (empty($saved_ids)) $sql .= " AND 1=0";
        else {
            $sql .= " AND id IN (" . implode(',', array_fill(0, count($saved_ids), '?')) . ")";
            foreach ($saved_ids as $sid) { $params[] = $sid; $types .= "i"; }
        }
    }
    if ($grup !== '') {
        $sql .= " AND grup_series = ?";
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
        $lk_k = "%" . $kat . "%";
        array_push($params, $lk_k, $lk_k);
        $types .= "ss";
    }
}
$sql .= ($grup !== '') ? " ORDER BY tahun_rilis ASC, id ASC" : " ORDER BY id DESC";

$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$items = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
$focused_item = ($focus !== '' && !empty($items)) ? $items[0] : null;

$album_seasons = [];
$comments = [];
if ($focused_item) {
    $fid_c = (int)$focused_item['id'];
    $fgrup = trim((string)($focused_item['grup_series'] ?? ''));
    if ($fgrup !== '') {
        $gs = mysqli_prepare($conn, "SELECT id, judul, tahun_rilis, poster_url FROM watchlist WHERE grup_series=? ORDER BY tahun_rilis ASC, id ASC");
        mysqli_stmt_bind_param($gs, "s", $fgrup);
        mysqli_stmt_execute($gs);
        $album_seasons = mysqli_fetch_all(mysqli_stmt_get_result($gs), MYSQLI_ASSOC);
    }
    $cm = mysqli_prepare(
        $conn,
        "SELECT c.id, c.username, c.komentar, c.created_at, u.nama_lengkap, u.avatar, r.rating AS user_rating
         FROM user_comments c
         LEFT JOIN users u ON u.username = c.username
         LEFT JOIN user_ratings r ON r.user_id = u.id AND r.watchlist_id = c.watchlist_id
         WHERE c.watchlist_id = ?
         ORDER BY c.id DESC"
    );
    mysqli_stmt_bind_param($cm, "i", $fid_c);
    mysqli_stmt_execute($cm);
    $comments = mysqli_fetch_all(mysqli_stmt_get_result($cm), MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $profil_data ? 'Profil ' . htmlspecialchars($profil_data['nama_lengkap']) : ($focused_item ? htmlspecialchars($focused_item['judul']) : ($grup !== '' ? 'Album ' . htmlspecialchars($grup) : ($view === 'watchlist' ? 'Watchlist' : 'Kategori & Katalog'))); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <a href="index.php" class="brand-logo" aria-label="Home">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 11v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8H4z"/>
                <path d="M4 11l2-5h12l2 5H4z"/>
                <path d="M9 6l1.5 5M14 6l1.5 5"/>
            </svg>
        </a>
        <nav class="pill-nav">
            <a href="index.php" class="nav-pill">Home</a>
            <a href="watchlist.php?view=all" class="nav-pill <?php echo (!$profil_data && !$focused_item && $view !== 'watchlist') ? 'active' : ''; ?>">Kategori</a>
            <a href="watchlist.php?view=watchlist" class="nav-pill <?php echo $view === 'watchlist' ? 'active' : ''; ?>">Watchlist</a>
            <button type="button" class="nav-search-trigger" id="openSearchBtn" aria-label="Cari judul">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <span>Search</span>
            </button>
            <?php if (is_logged_in()) { ?>
                <a href="watchlist.php?profil=<?php echo urlencode($user_name); ?>" class="role-chip" style="text-decoration:none;">@<?php echo htmlspecialchars($user_name); ?></a>
                <a href="login.php?logout=1" class="nav-avatar-btn" title="Keluar" aria-label="Keluar">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 12c2.7 0 5-2.3 5-5s-2.3-5-5-5-5 2.3-5 5 2.3 5 5 5zm0 2.5c-3.6 0-8 1.8-8 4.5V21h16v-2c0-2.7-4.4-4.5-8-4.5z"/>
                    </svg>
                </a>
            <?php } else { ?>
                <a href="login.php" class="nav-avatar-btn" title="Akun" aria-label="Akun">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 12c2.7 0 5-2.3 5-5s-2.3-5-5-5-5 2.3-5 5 2.3 5 5 5zm0 2.5c-3.6 0-8 1.8-8 4.5V21h16v-2c0-2.7-4.4-4.5-8-4.5z"/>
                    </svg>
                </a>
            <?php } ?>
        </nav>
    </header>

    <div class="quick-search-wrap" id="quickSearchWrap">
        <div class="search-modal-box">
            <form action="watchlist.php" method="GET" class="quick-search-form">
                <input type="text" name="q" id="quickSearchInput" class="quick-search-input" value="<?php echo htmlspecialchars($q); ?>" placeholder="Ketik judul film, anime, atau K-drama..." autocomplete="off">
                <button type="submit" class="btn-search-go">Cari</button>
                <button type="button" class="search-close-btn" id="closeSearchBtn">ESC</button>
            </form>
            <div class="search-results-dropdown" id="searchResultsDropdown"></div>
        </div>
    </div>

    <main class="container-page" style="padding-top:105px;">
        <?php if ($profil_data) {
            $is_own_profil = is_logged_in() && ($user_name === $profil_data['username']);
            $av = !empty($profil_data['avatar']) ? $profil_data['avatar'] : '';
        ?>
            <div class="page-header-row">
                <div>
                    <a href="index.php" class="see-all-link">← Kembali ke Home</a>
                    <h1 style="margin-top:8px;">Profil Pengguna</h1>
                </div>
            </div>

            <div class="card" style="flex-direction:row;flex-wrap:wrap;gap:22px;padding:22px;margin-bottom:24px;align-items:center;">
                <?php if ($av !== '') { ?>
                    <img src="<?php echo htmlspecialchars($av); ?>" alt="Avatar" style="width:96px;height:96px;border-radius:50%;object-fit:cover;border:2px solid gold;">
                <?php } else { ?>
                    <div style="width:96px;height:96px;border-radius:50%;background:dimgray;display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;color:white;">
                        <?php echo strtoupper(substr($profil_data['username'], 0, 1)); ?>
                    </div>
                <?php } ?>
                <div style="flex:1;min-width:240px;">
                    <h2 style="margin:0;font-size:22px;"><?php echo htmlspecialchars($profil_data['nama_lengkap']); ?></h2>
                    <p style="margin:4px 0 8px;color:gold;font-size:13px;font-weight:700;">@<?php echo htmlspecialchars($profil_data['username']); ?> • <?php echo strtoupper(htmlspecialchars($profil_data['role'])); ?></p>
                    <p style="margin:0;color:gainsboro;font-size:14px;"><?php echo htmlspecialchars(!empty($profil_data['bio']) ? $profil_data['bio'] : 'Belum ada bio profil.'); ?></p>
                </div>
            </div>

            <?php if ($is_own_profil) { ?>
                <form method="POST" enctype="multipart/form-data" class="card" style="padding:20px;gap:12px;margin-bottom:26px;">
                    <h3 style="margin:0;font-size:16px;">Edit Profil Kamu</h3>
                    <input type="hidden" name="act" value="update_profile">
                    <input type="hidden" name="old_avatar" value="<?php echo htmlspecialchars($av); ?>">
                    <input type="text" name="nama_lengkap" class="filter-input" value="<?php echo htmlspecialchars($profil_data['nama_lengkap']); ?>" placeholder="Nama lengkap" required>
                    <input type="text" name="bio" class="filter-input" value="<?php echo htmlspecialchars($profil_data['bio'] ?? ''); ?>" placeholder="Tulis bio singkat...">
                    <label style="font-size:12px;color:gainsboro;">Foto Profil (JPG/PNG/WEBP):</label>
                    <input type="file" name="avatar_file" accept="image/*" style="color:white;font-size:13px;">
                    <button type="submit" class="btn-mylist-primary" style="width:fit-content;">Simpan Profil</button>
                </form>
            <?php } ?>

            <?php if (!empty($all_users)) { ?>
                <h3 style="margin:0 0 10px;font-size:15px;">Jelajahi Akun Lain</h3>
                <div class="category-chip-bar" style="margin-bottom:24px;">
                    <?php foreach ($all_users as $au_item) { ?>
                        <a href="watchlist.php?profil=<?php echo urlencode($au_item['username']); ?>" class="cat-chip <?php echo $au_item['username'] === $profil_data['username'] ? 'active' : ''; ?>">
                            @<?php echo htmlspecialchars($au_item['username']); ?>
                        </a>
                    <?php } ?>
                </div>
            <?php } ?>

            <h3 style="margin:0 0 14px;font-size:17px;">Watchlist @<?php echo htmlspecialchars($profil_data['username']); ?> (<?php echo count($profil_list); ?>)</h3>
            <section class="grid-watchlist">
                <?php if (empty($profil_list)) { ?>
                    <p class="empty-note">Akun ini belum menambahkan judul ke watchlist.</p>
                <?php } else {
                    foreach ($profil_list as $prow) {
                        $pid_p = (int)$prow['id'];
                        $pposter = !empty($prow['poster_url']) ? $prow['poster_url'] : $default_poster;
                        $p_stat = $rating_stats_map[$pid_p] ?? null;
                        $p_meta = implode(' • ', array_filter([$prow['kategori'] ?? '', $prow['genre'] ?? '', $prow['tahun_rilis'] ?? '']));
                ?>
                    <article class="card">
                        <a href="watchlist.php?focus=<?php echo urlencode($prow['judul']); ?>">
                            <img src="<?php echo htmlspecialchars($pposter); ?>" alt="<?php echo htmlspecialchars($prow['judul']); ?>" class="card-poster">
                        </a>
                        <div class="card-body">
                            <h2 class="card-title"><a href="watchlist.php?focus=<?php echo urlencode($prow['judul']); ?>" style="color:inherit;text-decoration:none;"><?php echo htmlspecialchars($prow['judul']); ?></a></h2>
                            <div class="card-meta"><?php echo htmlspecialchars($p_meta); ?></div>
                            <span class="badge"><?php echo htmlspecialchars($prow['status_user'] ?? 'Mau Ditonton'); ?></span>
                            <?php if ($p_stat) { ?>
                                <div class="rating-row"><span class="score-badge">★ <?php echo $p_stat['skor']; ?>/10</span><span><?php echo $p_stat['jumlah']; ?> rating</span></div>
                            <?php } ?>
                        </div>
                    </article>
                <?php } } ?>
            </section>

        <?php } elseif ($focused_item) {
            $fid = (int)$focused_item['id'];
            $fsaved = in_array($fid, $saved_ids, true);
            $fposter = !empty($focused_item['poster_url']) ? $focused_item['poster_url'] : $default_poster;
            $fstatus_user = $user_wl_map[$fid] ?? 'Mau Ditonton';
            $f_stat = $rating_stats_map[$fid] ?? null;
            $my_rate = $user_ratings_map[$fid] ?? 0;
            $fgrup_name = trim((string)($focused_item['grup_series'] ?? ''));
            $f_meta = implode(' • ', array_filter([$focused_item['kategori'] ?? '', $focused_item['genre'] ?? '', $focused_item['tahun_rilis'] ?? '']));
        ?>
            <div class="page-header-row">
                <div>
                    <a href="index.php" class="see-all-link">← Kembali ke Home</a>
                    <h1 style="margin-top:8px;"><?php echo htmlspecialchars($focused_item['judul']); ?></h1>
                    <p class="page-subtitle"><?php echo htmlspecialchars($f_meta); ?></p>
                </div>
                <div class="header-actions">
                    <?php if ($fgrup_name !== '') { ?>
                        <a href="watchlist.php?view=all&grup=<?php echo urlencode($fgrup_name); ?>" class="btn-dark">Album <?php echo htmlspecialchars($fgrup_name); ?></a>
                    <?php } ?>
                    <a href="watchlist.php?view=all" class="btn-dark">Semua Judul</a>
                    <?php if ($is_admin) { ?>
                        <a href="kelola_judul.php?id=<?php echo $fid; ?>" class="btn-edit">Edit / Hapus</a>
                    <?php } ?>
                </div>
            </div>

            <?php if (count($album_seasons) > 1) { ?>
                <div class="card" style="padding:16px 20px;margin-bottom:20px;gap:10px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                        <strong style="font-size:14px;color:gold;">Album <?php echo htmlspecialchars($fgrup_name); ?> (<?php echo count($album_seasons); ?> Season)</strong>
                        <a href="watchlist.php?view=all&grup=<?php echo urlencode($fgrup_name); ?>" class="see-all-link">Lihat Semua Season →</a>
                    </div>
                    <div class="category-chip-bar" style="margin:0;">
                        <?php foreach ($album_seasons as $sn) { ?>
                            <a href="watchlist.php?focus=<?php echo urlencode($sn['judul']); ?>" class="cat-chip <?php echo ((int)$sn['id'] === $fid) ? 'active' : ''; ?>">
                                <?php echo htmlspecialchars($sn['judul']); ?><?php echo !empty($sn['tahun_rilis']) ? ' (' . htmlspecialchars($sn['tahun_rilis']) . ')' : ''; ?>
                            </a>
                        <?php } ?>
                    </div>
                </div>
            <?php } ?>

            <div class="card" style="flex-direction:row;flex-wrap:wrap;gap:22px;padding:22px;margin-bottom:26px;">
                <img src="<?php echo htmlspecialchars($fposter); ?>" alt="<?php echo htmlspecialchars($focused_item['judul']); ?>" style="width:240px;height:320px;object-fit:cover;border-radius:14px;">
                <div style="flex:1;min-width:260px;display:flex;flex-direction:column;justify-content:center;gap:14px;">
                    <div class="rating-row" style="margin:0;">
                        <?php if ($f_stat) { ?>
                            <span class="score-badge">★ <?php echo $f_stat['skor']; ?>/10</span>
                            <span><?php echo $f_stat['jumlah']; ?> rating user</span>
                        <?php } else { ?>
                            <span style="font-size:12px;color:silver;">Belum ada rating user</span>
                        <?php } ?>
                        <?php if ($fsaved) { ?>
                            <span class="badge" style="margin:0;"><?php echo htmlspecialchars($fstatus_user); ?></span>
                            <span class="saved-pill" style="margin:0;">Di Watchlist</span>
                        <?php } ?>
                    </div>
                    <p class="hero-desc" style="margin:0;"><?php echo htmlspecialchars(!empty($focused_item['ulasan']) ? $focused_item['ulasan'] : 'Belum ada ulasan untuk judul ini.'); ?></p>

                    <?php if (is_logged_in()) { ?>
                        <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <input type="hidden" name="act" value="rate_title">
                            <input type="hidden" name="wid" value="<?php echo $fid; ?>">
                            <input type="hidden" name="focus" value="<?php echo htmlspecialchars($focused_item['judul']); ?>">
                            <label style="font-size:12px;font-weight:700;color:gainsboro;">Rating Kamu:</label>
                            <select name="rating" class="filter-select">
                                <option value="">Pilih 1-10</option>
                                <?php for ($n = 1; $n <= 10; $n++) { ?>
                                    <option value="<?php echo $n; ?>" <?php echo $my_rate === $n ? 'selected' : ''; ?>><?php echo $n; ?>/10</option>
                                <?php } ?>
                            </select>
                            <button type="submit" class="btn-filter-apply">Beri Rating</button>
                        </form>

                        <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <input type="hidden" name="act" value="save_watchlist">
                            <input type="hidden" name="wid" value="<?php echo $fid; ?>">
                            <input type="hidden" name="focus" value="<?php echo htmlspecialchars($focused_item['judul']); ?>">
                            <select name="status_user" class="filter-select">
                                <?php foreach ($status_opsi as $so) { ?>
                                    <option value="<?php echo $so; ?>" <?php echo $fstatus_user === $so ? 'selected' : ''; ?>><?php echo $so; ?></option>
                                <?php } ?>
                            </select>
                            <button type="submit" class="btn-mylist-primary"><?php echo $fsaved ? 'Simpan Status Watchlist' : '+ Masukkan ke Watchlist'; ?></button>
                        </form>

                        <?php if ($fsaved) { ?>
                            <form method="POST">
                                <input type="hidden" name="act" value="remove_watchlist">
                                <input type="hidden" name="wid" value="<?php echo $fid; ?>">
                                <input type="hidden" name="focus" value="<?php echo htmlspecialchars($focused_item['judul']); ?>">
                                <button type="submit" class="btn-dark">Hapus dari Watchlist</button>
                            </form>
                        <?php } ?>
                    <?php } else { ?>
                        <div class="header-actions" style="margin-top:4px;">
                            <a href="login.php" class="btn-mylist-primary">Login untuk Rating, Komentar &amp; Watchlist</a>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <section class="card" style="padding:22px;gap:16px;">
                <h2 style="margin:0;font-size:18px;">Komentar Publik (<?php echo count($comments); ?>)</h2>
                <?php if (is_logged_in()) { ?>
                    <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
                        <input type="hidden" name="act" value="add_comment">
                        <input type="hidden" name="wid" value="<?php echo $fid; ?>">
                        <input type="hidden" name="focus" value="<?php echo htmlspecialchars($focused_item['judul']); ?>">
                        <input type="text" name="komentar" class="filter-input" style="flex:1;min-width:220px;" placeholder="Tulis komentar publik sebagai @<?php echo htmlspecialchars($user_name); ?>..." required>
                        <button type="submit" class="btn-mylist-primary">Kirim Komentar</button>
                    </form>
                <?php } ?>
                <?php if (empty($comments)) { ?>
                    <p class="empty-note" style="margin:0;">Belum ada komentar. Jadilah yang pertama berkomentar!</p>
                <?php } else {
                    foreach ($comments as $c) {
                        $c_av = !empty($c['avatar']) ? $c['avatar'] : '';
                ?>
                    <div style="display:flex;gap:12px;align-items:flex-start;padding:12px;border-radius:12px;background:rgba(255,255,255,0.04);">
                        <a href="watchlist.php?profil=<?php echo urlencode($c['username']); ?>" style="text-decoration:none;">
                            <?php if ($c_av !== '') { ?>
                                <img src="<?php echo htmlspecialchars($c_av); ?>" alt="Avatar" style="width:38px;height:38px;border-radius:50%;object-fit:cover;">
                            <?php } else { ?>
                                <div style="width:38px;height:38px;border-radius:50%;background:dimgray;display:flex;align-items:center;justify-content:center;font-weight:700;color:white;">
                                    <?php echo strtoupper(substr($c['username'], 0, 1)); ?>
                                </div>
                            <?php } ?>
                        </a>
                        <div style="flex:1;">
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <a href="watchlist.php?profil=<?php echo urlencode($c['username']); ?>" style="color:white;font-weight:700;font-size:13px;text-decoration:none;">
                                    <?php echo htmlspecialchars($c['nama_lengkap'] ?: $c['username']); ?> <span style="color:silver;font-weight:400;">@<?php echo htmlspecialchars($c['username']); ?></span>
                                </a>
                                <?php if (!empty($c['user_rating'])) { ?>
                                    <span class="score-badge" style="font-size:11px;padding:2px 7px;">★ <?php echo (int)$c['user_rating']; ?>/10</span>
                                <?php } ?>
                                <span style="font-size:11px;color:gray;"><?php echo htmlspecialchars($c['created_at']); ?></span>
                            </div>
                            <p style="margin:6px 0 0;font-size:14px;color:gainsboro;line-height:1.45;"><?php echo nl2br(htmlspecialchars($c['komentar'])); ?></p>
                        </div>
                        <?php if (is_logged_in() && ($user_name === $c['username'] || $is_admin)) { ?>
                            <form method="POST">
                                <input type="hidden" name="act" value="del_comment">
                                <input type="hidden" name="cid" value="<?php echo (int)$c['id']; ?>">
                                <input type="hidden" name="focus" value="<?php echo htmlspecialchars($focused_item['judul']); ?>">
                                <button type="submit" class="btn-dark" style="padding:4px 9px;font-size:11px;">Hapus</button>
                            </form>
                        <?php } ?>
                    </div>
                <?php } } ?>
            </section>

        <?php } else { ?>
            <div class="page-header-row">
                <div>
                    <h1><?php echo $grup !== '' ? 'Album: ' . htmlspecialchars($grup) : ($view === 'watchlist' ? 'Watchlist Kamu' : ($kat !== 'Semua' && $kat !== '' ? htmlspecialchars($kat) : 'Kategori & Katalog')); ?></h1>
                    <p class="page-subtitle"><?php echo $grup !== '' ? 'Semua season dalam satu album series (' . count($items) . ' judul).' : ($view === 'watchlist' ? 'Daftar tontonan tersimpan (' . count($saved_ids) . ' judul).' : 'Pilih kategori untuk memunculkan judul sesuai genre.'); ?></p>
                </div>
                <div class="header-actions">
                    <?php if ($grup !== '') { ?><a href="watchlist.php?view=all" class="btn-dark">Semua Judul</a><?php } ?>
                    <?php if (is_logged_in()) { ?><a href="watchlist.php?profil=<?php echo urlencode($user_name); ?>" class="btn-dark">Profil Saya</a><?php } ?>
                    <?php if ($is_admin) { ?><a href="kelola_judul.php" class="btn-add">+ Tambah Judul</a><?php } ?>
                </div>
            </div>

            <div class="category-chip-bar">
                <?php foreach ($kategori_list as $k) { ?>
                    <a href="watchlist.php?view=<?php echo urlencode($view); ?>&kategori=<?php echo urlencode($k); ?><?php echo $q !== '' ? '&q=' . urlencode($q) : ''; ?>" class="cat-chip <?php echo ($grup === '' && ($kat === $k || ($k === 'Semua' && $kat === ''))) ? 'active' : ''; ?>">
                        <?php echo htmlspecialchars($k); ?>
                    </a>
                <?php } ?>
            </div>

            <form method="GET" action="watchlist.php" class="filter-bar">
                <input type="hidden" name="view" value="<?php echo htmlspecialchars($view); ?>">
                <input type="text" name="q" class="filter-input" placeholder="Cari judul, genre, atau album..." value="<?php echo htmlspecialchars($q); ?>">
                <select name="kategori" class="filter-select">
                    <?php foreach ($kategori_list as $k) { ?>
                        <option value="<?php echo $k; ?>" <?php echo $kat === $k ? 'selected' : ''; ?>><?php echo $k === 'Semua' ? 'Kategori: Semua' : $k; ?></option>
                    <?php } ?>
                </select>
                <button type="submit" class="btn-filter-apply">Filter</button>
                <a href="watchlist.php?view=<?php echo urlencode($view); ?>" class="btn-dark">Reset</a>
            </form>

            <section class="grid-watchlist">
                <?php if (empty($items)) { ?>
                    <p class="empty-note">Belum ada judul di watchlist atau filter ini.</p>
                <?php } else {
                    foreach ($items as $row) {
                        $id = (int)$row['id'];
                        $is_saved = in_array($id, $saved_ids, true);
                        $st_pilihan = $user_wl_map[$id] ?? 'Mau Ditonton';
                        $my_rate = $user_ratings_map[$id] ?? 0;
                        $r_stat = $rating_stats_map[$id] ?? null;
                        $poster_card = !empty($row['poster_url']) ? $row['poster_url'] : $default_poster;
                        $row_grup = trim((string)($row['grup_series'] ?? ''));
                        $row_meta = implode(' • ', array_filter([$row['kategori'] ?? '', $row['genre'] ?? '', $row['tahun_rilis'] ?? '']));
                ?>
                    <article class="card">
                        <a href="watchlist.php?focus=<?php echo urlencode($row['judul']); ?>">
                            <img src="<?php echo htmlspecialchars($poster_card); ?>" alt="<?php echo htmlspecialchars($row['judul']); ?>" class="card-poster">
                        </a>
                        <div class="card-body">
                            <h2 class="card-title"><a href="watchlist.php?focus=<?php echo urlencode($row['judul']); ?>" style="color:inherit;text-decoration:none;"><?php echo htmlspecialchars($row['judul']); ?></a></h2>
                            <div class="card-meta"><?php echo htmlspecialchars($row_meta); ?></div>
                            <?php if ($row_grup !== '') { ?>
                                <a href="watchlist.php?view=all&grup=<?php echo urlencode($row_grup); ?>" class="saved-pill" style="text-decoration:none;display:inline-block;margin-bottom:4px;">Album: <?php echo htmlspecialchars($row_grup); ?></a>
                            <?php } ?>
                            <?php if ($is_saved) { ?>
                                <span class="badge"><?php echo htmlspecialchars($st_pilihan); ?></span>
                                <span class="saved-pill">Di Watchlist</span>
                            <?php } ?>
                            <div class="rating-row">
                                <?php if ($r_stat) { ?>
                                    <span class="score-badge"><?php echo $r_stat['skor']; ?>/10</span>
                                    <span>Skor User (<?php echo $r_stat['jumlah']; ?>)</span>
                                <?php } else { ?>
                                    <span style="font-size:12px;color:silver;">Belum ada rating</span>
                                <?php } ?>
                            </div>
                            <?php if (!empty($row['ulasan'])) { ?>
                                <div class="card-ulasan"><?php echo htmlspecialchars($row['ulasan']); ?></div>
                            <?php } ?>
                        </div>
                        <div class="card-actions" style="flex-direction:column;">
                            <?php if (is_logged_in()) { ?>
                                <form method="POST" style="display:flex;gap:6px;width:100%;">
                                    <input type="hidden" name="act" value="rate_title">
                                    <input type="hidden" name="wid" value="<?php echo $id; ?>">
                                    <select name="rating" class="filter-select" style="padding:7px 8px;font-size:12px;">
                                        <option value="">Rating</option>
                                        <?php for ($n = 1; $n <= 10; $n++) { ?>
                                            <option value="<?php echo $n; ?>" <?php echo $my_rate === $n ? 'selected' : ''; ?>><?php echo $n; ?>/10</option>
                                        <?php } ?>
                                    </select>
                                    <button type="submit" class="btn-filter-apply" style="flex:1;">Beri Rating</button>
                                </form>
                                <form method="POST" style="display:flex;gap:6px;width:100%;">
                                    <input type="hidden" name="act" value="save_watchlist">
                                    <input type="hidden" name="wid" value="<?php echo $id; ?>">
                                    <select name="status_user" class="filter-select" style="padding:7px 8px;font-size:12px;">
                                        <?php foreach ($status_opsi as $so) { ?>
                                            <option value="<?php echo $so; ?>" <?php echo $st_pilihan === $so ? 'selected' : ''; ?>><?php echo $so; ?></option>
                                        <?php } ?>
                                    </select>
                                    <button type="submit" class="btn-save-list" style="flex:1;"><?php echo $is_saved ? 'Ubah Status' : '+ Watchlist'; ?></button>
                                </form>
                                <?php if ($is_saved) { ?>
                                    <form method="POST" class="delete-form">
                                        <input type="hidden" name="act" value="remove_watchlist">
                                        <input type="hidden" name="wid" value="<?php echo $id; ?>">
                                        <button type="submit" class="btn-dark">Hapus Watchlist</button>
                                    </form>
                                <?php } ?>
                            <?php } ?>
                            <?php if ($is_admin) { ?>
                                <div style="display:flex;gap:8px;width:100%;">
                                    <a href="kelola_judul.php?id=<?php echo $id; ?>" class="btn-edit" style="flex:1;text-align:center;">Edit</a>
                                    <form method="POST" action="kelola_judul.php" class="delete-form">
                                        <input type="hidden" name="act" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                                        <button type="submit" class="btn-delete">Hapus</button>
                                    </form>
                                </div>
                            <?php } ?>
                        </div>
                    </article>
                <?php } } ?>
            </section>
        <?php } ?>
    </main>

    <script src="assets/js/script.js"></script>
</body>
</html>