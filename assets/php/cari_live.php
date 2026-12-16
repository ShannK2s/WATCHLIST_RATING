<?php
require_once '../config/koneksi.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if ($q === '') {
    echo json_encode(['items' => []]);
    exit;
}

$like = '%' . $q . '%';
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, judul, kategori, tahun_rilis, status, rating, poster_url
     FROM watchlist
     WHERE judul LIKE ? OR kategori LIKE ?
     ORDER BY id DESC LIMIT 6"
);
mysqli_stmt_bind_param($stmt, "ss", $like, $like);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$items = [];
while ($r = mysqli_fetch_assoc($res)) {
    $items[] = [
        'id' => (int)$r['id'],
        'judul' => $r['judul'],
        'kategori' => $r['kategori'],
        'tahun_rilis' => $r['tahun_rilis'] ?: '2026',
        'rating_label' => (int)$r['rating'] . '/10',
        'poster_url' => !empty($r['poster_url']) ? $r['poster_url'] : 'assets/posters/stranger-things.jpg'
    ];
}

echo json_encode(['items' => $items]);