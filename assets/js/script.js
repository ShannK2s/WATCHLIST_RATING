document.addEventListener("DOMContentLoaded", function () {
    var openBtn = document.getElementById("openSearchBtn");
    var closeBtn = document.getElementById("closeSearchBtn");
    var wrap = document.getElementById("quickSearchWrap");
    var input = document.getElementById("quickSearchInput");
    var drop = document.getElementById("searchResultsDropdown");
    var nextBtn = document.getElementById("providerNextBtn");
    var provRow = document.getElementById("providerRow");
    var timer = null;

    function openSearch() {
        if (!wrap) return;
        wrap.classList.add("open");
        if (input) setTimeout(function () { input.focus(); }, 20);
    }

    function closeSearch() {
        if (wrap) wrap.classList.remove("open");
    }

    if (openBtn) openBtn.addEventListener("click", function (e) { e.preventDefault(); openSearch(); });
    if (closeBtn) closeBtn.addEventListener("click", closeSearch);
    if (wrap) wrap.addEventListener("click", function (e) { if (e.target === wrap) closeSearch(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") closeSearch(); });

    if (nextBtn && provRow) {
        nextBtn.addEventListener("click", function () {
            provRow.scrollBy({ left: 260, behavior: "smooth" });
        });
    }

    if (input && drop) {
        input.addEventListener("input", function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (!q) {
                drop.classList.remove("active");
                drop.innerHTML = "";
                return;
            }
            timer = setTimeout(function () {
                fetch("actions/cari_live.php?q=" + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        var list = data.items || [];
                        drop.classList.add("active");
                        if (!list.length) {
                            drop.innerHTML = '<div class="search-empty-hint">Tidak ada judul cocok untuk "' + q + '"</div>';
                            return;
                        }
                        drop.innerHTML = list.map(function (it) {
                            return '<a href="watchlist.php?view=all&q=' + encodeURIComponent(it.judul) + '" class="search-result-item">' +
                                '<img src="' + it.poster_url + '" class="search-result-thumb" alt="">' +
                                '<div class="search-result-info"><div class="search-result-title">' + it.judul + '</div>' +
                                '<div class="search-result-meta">' + it.kategori + ' • ' + it.tahun_rilis + '</div></div>' +
                                '<span class="search-result-score">' + it.rating_label + '</span></a>';
                        }).join("");
                    });
            }, 120);
        });
    }
});