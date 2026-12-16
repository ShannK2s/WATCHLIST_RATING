<?php
require_once 'config/koneksi.php';

if (!is_logged_in() || !is_admin()) {
    header("Location: login.php");
    exit;
}

$kat_genre_map = [
    'Anime'   => ['Action', 'Adventure', 'Comedy', 'Romance', 'Fantasy', 'Sci-Fi', 'Slice of Life', 'Drama', 'Horror'],
    'K-Drama' => ['Romance', 'Comedy', 'Drama', 'Melodrama', 'Thriller', 'Mystery', 'Fantasy'],
    'Horror'  => ['Supernatural', 'Slasher', 'Psychological', 'Mystery', 'Thriller'],
    'Comedy'  => ['Comedy', 'Romance', 'Action', 'Drama', 'Slice of Life', 'Sitcom'],
    'Romance' => ['Romance', 'Comedy', 'Drama', 'Melodrama', 'Fantasy'],
    'Movie'   => ['Action', 'Adventure', 'Comedy', 'Romance', 'Sci-Fi', 'Drama', 'Thriller', 'Fantasy', 'Horror'],
    'Series'  => ['Drama', 'Action', 'Comedy', 'Romance', 'Sci-Fi', 'Thriller', 'Mystery', 'Crime']
];
$kat_list = array_keys($kat_genre_map);

$edit_id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$item = null;
if ($edit_id > 0) {
    $st = mysqli_prepare($conn, "SELECT * FROM watchlist WHERE id=?");
    mysqli_stmt_bind_param($st, "i", $edit_id);
    mysqli_stmt_execute($st);
    $item = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
}

$admin_id = (int)($_SESSION['user_id'] ?? 0);
if ($admin_id <= 0 && !empty($_SESSION['username'])) {
    $u = mysqli_prepare($conn, "SELECT id FROM users WHERE username=? LIMIT 1");
    mysqli_stmt_bind_param($u, "s", $_SESSION['username']);
    mysqli_stmt_execute($u);
    if ($ur = mysqli_fetch_assoc(mysqli_stmt_get_result($u))) $admin_id = (int)$ur['id'];
}
if ($admin_id <= 0) {
    $any = mysqli_query($conn, "SELECT id FROM users ORDER BY id ASC LIMIT 1");
    if ($any && $ar = mysqli_fetch_assoc($any)) $admin_id = (int)$ar['id'];
}

function simpan_poster($old = '') {
    if (empty($_FILES['poster_file']['name']) || $_FILES['poster_file']['error'] !== UPLOAD_ERR_OK) return $old;
    $ext = strtolower(pathinfo($_FILES['poster_file']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return $old;
    if (!is_dir('assets/posters')) mkdir('assets/posters', 0777, true);
    $dest = 'assets/posters/poster_' . time() . '_' . rand(100, 999) . '.' . $ext;
    return move_uploaded_file($_FILES['poster_file']['tmp_name'], $dest) ? $dest : $old;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'delete' && $edit_id > 0) {
        foreach (['user_watchlist', 'user_ratings', 'user_comments'] as $tbl) {
            $d = mysqli_prepare($conn, "DELETE FROM `$tbl` WHERE watchlist_id=?");
            mysqli_stmt_bind_param($d, "i", $edit_id);
            mysqli_stmt_execute($d);
        }
        $dw = mysqli_prepare($conn, "DELETE FROM watchlist WHERE id=?");
        mysqli_stmt_bind_param($dw, "i", $edit_id);
        mysqli_stmt_execute($dw);
        header("Location: watchlist.php?view=all");
        exit;
    }

    $judul = trim($_POST['judul'] ?? '');
    $grup_series = trim($_POST['grup_series'] ?? '');

    $raw_kat = $_POST['kategori_arr'] ?? [];
    if (!is_array($raw_kat)) $raw_kat = [];
    $valid_kat = [];
    foreach ($raw_kat as $rk) {
        $k_bersih = trim((string)$rk);
        if (in_array($k_bersih, $kat_list, true) && !in_array($k_bersih, $valid_kat, true)) {
            $valid_kat[] = $k_bersih;
        }
    }
    $valid_kat = array_slice($valid_kat, 0, 2);
    $kategori = !empty($valid_kat) ? implode(', ', $valid_kat) : 'Movie';

    $genre = trim($_POST['genre'] ?? '');
    $tahun = trim($_POST['tahun_rilis'] ?? '');
    $ulasan = trim($_POST['ulasan'] ?? '');
    $poster_url = simpan_poster(trim($_POST['old_poster'] ?? ''));

    if ($judul !== '') {
        if ($act === 'edit' && $edit_id > 0) {
            $up = mysqli_prepare($conn, "UPDATE watchlist SET judul=?, grup_series=?, kategori=?, genre=?, tahun_rilis=?, ulasan=?, poster_url=? WHERE id=?");
            mysqli_stmt_bind_param($up, "sssssssi", $judul, $grup_series, $kategori, $genre, $tahun, $ulasan, $poster_url, $edit_id);
            mysqli_stmt_execute($up);
            header("Location: watchlist.php?focus=" . urlencode($judul));
            exit;
        }
        if ($act === 'add') {
            $ins = mysqli_prepare($conn, "INSERT INTO watchlist (admin_id, judul, grup_series, kategori, genre, tahun_rilis, status, rating, ulasan, poster_url) VALUES (?, ?, ?, ?, ?, ?, 'Mau Ditonton', 0, ?, ?)");
            mysqli_stmt_bind_param($ins, "isssssss", $admin_id, $judul, $grup_series, $kategori, $genre, $tahun, $ulasan, $poster_url);
            mysqli_stmt_execute($ins);
            header("Location: watchlist.php?view=all");
            exit;
        }
    }
}

$selected_kats = [];
if (!empty($item['kategori'])) {
    foreach (explode(',', $item['kategori']) as $bagian) {
        $b_bersih = trim($bagian);
        if (in_array($b_bersih, $kat_list, true) && !in_array($b_bersih, $selected_kats, true) && count($selected_kats) < 2) {
            $selected_kats[] = $b_bersih;
        }
    }
}
if (empty($selected_kats)) $selected_kats = ['Movie'];
$cur_genre = $item['genre'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $item ? 'Edit Judul' : 'Tambah Judul'; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <main class="container-page" style="max-width:640px;">
        <a href="watchlist.php?view=all" class="see-all-link">← Kembali ke Katalog</a>
        <h1 style="margin-top:8px;"><?php echo $item ? 'Edit Judul' : 'Tambah Judul Baru'; ?></h1>

        <form method="POST" enctype="multipart/form-data" class="card" style="padding:22px;gap:14px;margin-top:16px;">
            <input type="hidden" name="act" value="<?php echo $item ? 'edit' : 'add'; ?>">
            <?php if ($item) { ?>
                <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                <input type="hidden" name="old_poster" value="<?php echo htmlspecialchars($item['poster_url'] ?? ''); ?>">
            <?php } ?>

            <label style="font-size:12px;color:gainsboro;">Judul (bisa per season, misal: Stranger Things S1)</label>
            <input type="text" name="judul" class="filter-input" value="<?php echo htmlspecialchars($item['judul'] ?? ''); ?>" required>

            <label style="font-size:12px;color:gainsboro;">Grup Album / Series (isi sama untuk S1, S2, S3 — kosongkan jika film tunggal)</label>
            <input type="text" name="grup_series" class="filter-input" value="<?php echo htmlspecialchars($item['grup_series'] ?? ''); ?>" placeholder="Contoh: Stranger Things">

            <label style="font-size:12px;color:gainsboro;">Kategori (pilih maksimal 2)</label>
            <div style="display:flex;flex-wrap:wrap;gap:10px;" id="katGroup">
                <?php foreach ($kat_list as $k) { ?>
                    <label style="display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;border:1px solid dimgray;background:rgba(255,255,255,0.05);font-size:13px;color:white;cursor:pointer;">
                        <input type="checkbox" name="kategori_arr[]" value="<?php echo $k; ?>" class="kat-chk" <?php echo in_array($k, $selected_kats, true) ? 'checked' : ''; ?>>
                        <span><?php echo $k; ?></span>
                    </label>
                <?php } ?>
            </div>

            <label style="font-size:12px;color:gainsboro;">Genre (menyesuaikan Kategori)</label>
            <select name="genre" id="genreSelect" class="filter-select" data-selected="<?php echo htmlspecialchars($cur_genre); ?>"></select>

            <label style="font-size:12px;color:gainsboro;">Tahun Rilis</label>
            <input type="text" name="tahun_rilis" class="filter-input" value="<?php echo htmlspecialchars($item['tahun_rilis'] ?? '2026'); ?>">

            <label style="font-size:12px;color:gainsboro;">Ulasan</label>
            <input type="text" name="ulasan" class="filter-input" value="<?php echo htmlspecialchars($item['ulasan'] ?? ''); ?>">

            <label style="font-size:12px;color:gainsboro;">Pilih Poster (JPG/PNG/WEBP)</label>
            <input type="file" name="poster_file" accept="image/*" style="color:white;font-size:13px;">

            <div style="display:flex;gap:10px;margin-top:6px;">
                <button type="submit" class="btn-mylist-primary"><?php echo $item ? 'Simpan Perubahan' : 'Simpan Judul'; ?></button>
                <a href="watchlist.php?view=all" class="btn-dark">Batal</a>
            </div>
        </form>

        <?php if ($item) { ?>
            <form method="POST" style="margin-top:14px;">
                <input type="hidden" name="act" value="delete">
                <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                <button type="submit" class="btn-delete">Hapus Judul Ini</button>
            </form>
        <?php } ?>
    </main>

    <script>
        const genreByKat = <?php echo json_encode($kat_genre_map); ?>;
        const katChecks = Array.from(document.querySelectorAll('.kat-chk'));
        const genreEl = document.getElementById('genreSelect');

        function isiGenre(selectedVal) {
            const active = katChecks.filter(c => c.checked).map(c => c.value);
            const merged = [...new Set((active.length ? active : ['Movie']).flatMap(k => genreByKat[k] || [])), 'Lainnya'];
            genreEl.innerHTML = '';
            merged.forEach(g => {
                const opt = document.createElement('option');
                opt.value = g;
                opt.textContent = g;
                if (selectedVal && g.toLowerCase() === selectedVal.toLowerCase()) opt.selected = true;
                genreEl.appendChild(opt);
            });
            if (selectedVal && !merged.some(g => g.toLowerCase() === selectedVal.toLowerCase())) {
                const customOpt = document.createElement('option');
                customOpt.value = selectedVal;
                customOpt.textContent = selectedVal;
                customOpt.selected = true;
                genreEl.appendChild(customOpt);
            }
        }

        katChecks.forEach(chk => {
            chk.addEventListener('change', () => {
                if (katChecks.filter(c => c.checked).length > 2) {
                    chk.checked = false;
                    return;
                }
                isiGenre(genreEl.value || '');
            });
        });

        isiGenre(genreEl.dataset.selected || '');
    </script>
</body>
</html>