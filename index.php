<?php
require_once 'config/koneksi.php';

$res = mysqli_query($conn, "SELECT * FROM watchlist ORDER BY id DESC");
$items = [];
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $items[] = $r;
    }
}

$default_poster = 'assets/posters/stranger-things.jpg';
$top = isset($items[0]) ? $items[0] : null;
$popular = array_slice($items, 0, 4);

$providers = [
    ['Netflix', 'https://www.netflix.com', 'prov-netflix', 'N'],
    ['Prime Video', 'https://www.primevideo.com', 'prov-prime', 'prime'],
    ['Disney+', 'https://www.disneyplus.com', 'prov-disney', 'Disney+'],
    ['Apple TV+', 'https://tv.apple.com', 'prov-appletvplus', 'tv+'],
    ['Hulu', 'https://www.hulu.com', 'prov-hulu', 'hulu'],
    ['Max', 'https://www.max.com', 'prov-max', 'HBO'],
    ['Crunchyroll', 'https://www.crunchyroll.com', 'prov-crunchyroll', 'CR']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - Watchlist</title>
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
            <a href="index.php" class="nav-pill active">Home</a>
            <a href="watchlist.php?view=all" class="nav-pill">Kategori</a>
            <a href="watchlist.php?view=watchlist" class="nav-pill">Watchlist</a>
            <button type="button" class="nav-search-trigger" id="openSearchBtn" aria-label="Cari judul">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <span>Search</span>
            </button>
            <?php if (is_logged_in()) { ?>
                <a href="watchlist.php?profil=<?php echo urlencode($_SESSION['username']); ?>" class="role-chip" style="text-decoration:none;" title="Profil Saya">@<?php echo htmlspecialchars($_SESSION['username']); ?></a>
                <a href="watchlist.php?profil=<?php echo urlencode($_SESSION['username']); ?>" class="nav-avatar-btn" title="Profil Saya" aria-label="Profil Saya">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 12c2.7 0 5-2.3 5-5s-2.3-5-5-5-5 2.3-5 5 2.3 5 5 5zm0 2.5c-3.6 0-8 1.8-8 4.5V21h16v-2c0-2.7-4.4-4.5-8-4.5z"/>
                    </svg>
                </a>
                <a href="login.php?logout=1" class="nav-pill" title="Keluar" style="color:#ff6b6b;">Logout</a>
            <?php } else { ?>
                <a href="login.php" class="nav-avatar-btn" title="Masuk / Daftar" aria-label="Akun">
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
                <input type="text" name="q" id="quickSearchInput" class="quick-search-input" placeholder="Ketik judul film, anime, atau K-drama..." autocomplete="off">
                <button type="submit" class="btn-search-go">Cari</button>
                <button type="button" class="search-close-btn" id="closeSearchBtn">ESC</button>
            </form>
            <div class="search-results-dropdown" id="searchResultsDropdown"></div>
        </div>
    </div>

    <?php if ($top) {
        $bg = !empty($top['poster_url']) ? $top['poster_url'] : $default_poster;
    ?>
    <section class="hero-slider">
        <div class="hero-slide">
            <img src="<?php echo htmlspecialchars($bg); ?>" alt="<?php echo htmlspecialchars($top['judul']); ?>" class="hero-bg-img">
            <div class="hero-gradient"></div>
            <div class="hero-content">
                <h1 class="hero-title"><?php echo htmlspecialchars(strtoupper($top['judul'])); ?></h1>
                <div class="hero-meta">
                    <span><?php echo htmlspecialchars($top['kategori']); ?></span>
                    <span>•</span>
                    <span><?php echo htmlspecialchars(!empty($top['tahun_rilis']) ? $top['tahun_rilis'] : '2026'); ?></span>
                </div>
                <p class="hero-desc"><?php echo htmlspecialchars(!empty($top['ulasan']) ? $top['ulasan'] : 'Tambah judul ke Watchlist, beri rating, dan diskusi di komentar.'); ?></p>
                <a href="watchlist.php?focus=<?php echo urlencode($top['judul']); ?>" class="btn-mylist-primary">+ Tambahkan ke Watchlist</a>
            </div>
        </div>
    </section>
    <?php } ?>

    <main class="home-main">
        <section class="home-section">
            <h2 class="section-heading">Browse by Provider</h2>
            <div class="provider-carousel-wrap">
                <div class="provider-row" id="providerRow">
                    <?php foreach ($providers as $p) { ?>
                        <a href="<?php echo htmlspecialchars($p[1]); ?>" target="_blank" rel="noopener noreferrer" class="provider-item">
                            <div class="provider-tile <?php echo htmlspecialchars($p[2]); ?>"><?php echo htmlspecialchars($p[3]); ?></div>
                            <span class="provider-caption"><?php echo htmlspecialchars($p[0]); ?></span>
                        </a>
                    <?php } ?>
                </div>
                <button type="button" class="provider-next-btn" id="providerNextBtn">›</button>
            </div>
        </section>

        <section class="home-section">
            <div class="section-head-flex">
                <h2 class="section-heading">Popular Titles</h2>
                <a href="watchlist.php?view=all" class="see-all-link">Semua Judul →</a>
            </div>
            <div class="popular-grid">
                <?php foreach ($popular as $it) {
                    $poster = !empty($it['poster_url']) ? $it['poster_url'] : $default_poster;
                ?>
                    <a href="watchlist.php?focus=<?php echo urlencode($it['judul']); ?>" class="popular-card">
                        <img src="<?php echo htmlspecialchars($poster); ?>" alt="<?php echo htmlspecialchars($it['judul']); ?>" class="popular-poster">
                        <div class="popular-overlay">
                            <h3 class="popular-title"><?php echo htmlspecialchars($it['judul']); ?></h3>
                        </div>
                    </a>
                <?php } ?>
            </div>
        </section>
    </main>

    <script src="assets/js/script.js"></script>
</body>
</html>