<?php
define('REP_APP', true);
require getenv('REPLICATOR_CONFIG_FILE') ?: dirname(__DIR__) . '/config/config.php';
rep_dashboard_require_admin();

try {
    $sites = rep_dashboard_sites();
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Kesalahan konfigurasi dashboard: ' . $error->getMessage();
    exit;
}

?><!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Replicator / Monitor · Dashboard v<?php echo REP_DASHBOARD_VERSION; ?></title>
    <link rel="stylesheet" href="assets/app.css?v=<?php echo REP_DASHBOARD_VERSION; ?>">
    <script src="assets/app.js?v=<?php echo REP_DASHBOARD_VERSION; ?>" defer></script>
</head>
<body>
<header class="masthead">
    <a class="wordmark" href="./" aria-label="Ringkasan Replicator"><span class="mark">R</span><span>REPLICATOR<small>MONITOR</small></span></a>
    <nav aria-label="Navigasi utama"><a class="active" href="#ringkasan">Ringkasan</a><a href="#sites">Site <span id="nav-count"><?php echo count($sites); ?></span></a></nav>
    <div class="mast-actions"><span class="live"><i></i> SISTEM AKTIF</span><button id="theme-toggle" class="icon-button" type="button" aria-label="Ganti mode gelap" title="Ganti mode gelap"><span class="theme-glyph">◐</span></button><button id="refresh-now" class="icon-button" type="button" aria-label="Muat ulang status" title="Muat ulang status">↻</button></div>
</header>
<main>
    <section class="hero bento-card" id="ringkasan">
        <div class="hero-copy">
            <p class="kicker">REPLIKASI / OPERASIONAL</p>
            <h1>Pantauan site<span class="period">.</span></h1>
            <p class="lede">Ringkasan kondisi agent, replikasi, dan database master/backup.</p>
        </div>
        <div class="hero-meta">
            <span class="meta-label">PEMERIKSAAN TERAKHIR</span>
            <strong id="last-updated">Menunggu data</strong>
            <span class="refresh-note"><i></i> Diperbarui otomatis setiap 15 detik</span>
        </div>
    </section>
    <section class="metrics" aria-label="Ringkasan armada">
        <article class="metric bento-card"><span class="metric-icon">01</span><span class="metric-label">SITE TERDAFTAR</span><strong id="metric-sites">—</strong><small>Semua lokasi</small></article>
        <article class="metric bento-card"><span class="metric-icon">02</span><span class="metric-label">SEHAT</span><strong id="metric-healthy">—</strong><small>Replikasi normal</small></article>
        <article class="metric bento-card"><span class="metric-icon">03</span><span class="metric-label">PERLU PERHATIAN</span><strong id="metric-attention">—</strong><small>Perlu pemeriksaan</small></article>
        <article class="metric bento-card metric-size"><span class="metric-icon">04</span><span class="metric-label">TOTAL UKURAN DB</span><strong id="metric-size">—</strong><small>Master + backup</small></article>
    </section>
    <section class="sites-panel bento-card" id="sites">
        <div class="section-heading">
            <div><p class="kicker">DAFTAR SITE</p><h2>Semua site <span id="site-count" aria-live="polite">(<?php echo count($sites); ?>)</span></h2><p class="section-caption">Pantau heartbeat dan kondisi database setiap lokasi.</p></div>
            <div class="heading-actions">
                <div class="layout-switch columns-switch" role="group" aria-label="Jumlah site per baris">
                    <button type="button" data-layout-columns="2" aria-pressed="true">2 site / baris</button>
                    <button type="button" data-layout-columns="1" aria-pressed="false">1 site / baris</button>
                </div>
                <button id="add-site" class="button button-dark" type="button"><span>+</span> Tambah site</button>
            </div>
        </div>
        <div class="site-toolbar">
            <form id="site-search-form" class="site-search" role="search">
                <label class="visually-hidden" for="site-search">Cari site</label>
                <input id="site-search" type="search" placeholder="Cari nama, hostname, atau ID site…" autocomplete="off">
                <button class="button button-light" type="submit">Cari</button>
            </form>
            <label class="sort-control">Urutkan
                <select id="site-sort">
                    <option value="input">Urutan input</option>
                    <option value="number">Nomor site</option>
                    <option value="name">Nama A–Z</option>
                    <option value="health">Status kesehatan</option>
                    <option value="recent">Laporan terbaru</option>
                </select>
            </label>
            <div class="layout-switch view-switch" role="group" aria-label="Mode tampilan site">
                <button type="button" data-site-view="minimal" aria-pressed="false">Minimal</button>
                <button type="button" data-site-view="detail" aria-pressed="true">Detail</button>
            </div>
        </div>
        <div id="status-banner" class="status-banner" role="status" hidden></div>
        <div class="site-grid" id="site-rows" data-columns="2" data-view="detail"><div class="empty-card">Memuat status site…</div></div>
    </section>
    <footer><span>REPLICATOR MONITOR <i>·</i> DASHBOARD v<?php echo REP_DASHBOARD_VERSION; ?></span><span>DASHBOARD TIDAK MENYIMPAN KREDENSIAL MYSQL</span></footer>
</main>
<dialog id="site-dialog">
    <form id="site-form" method="dialog">
        <div class="dialog-head"><div><p class="kicker">REGISTRY SITE</p><h2 id="dialog-title">Tambah site</h2></div><button class="icon-button close-dialog" type="button" aria-label="Tutup">×</button></div>
        <input type="hidden" name="id">
        <label>Nama site<input name="name" required maxlength="80" placeholder="Jakarta DC"></label>
        <label>Nomor site<input name="number" type="number" min="1" max="999999999" step="1" inputmode="numeric" list="site-number-suggestions" placeholder="Otomatis"><small>Nomor saran tersedia di pilihan input. Nomor boleh diganti selama belum dipakai site lain.</small></label>
        <datalist id="site-number-suggestions"><option id="site-number-suggestion-option" value="1"></option></datalist>
        <label>Token agent<input name="token" maxlength="256" autocomplete="off" placeholder="Kosongkan untuk dibuat otomatis"><small>Token unik per site. Salin ke installer (kolom Token agent) atau ke bagian <code>[monitor]</code> di <code>agent.ini</code>. Saat mengedit, kosongkan untuk mempertahankan token lama.</small></label>
        <p class="form-note">Laporan dikirim agent setiap ±60 detik. Status berubah menjadi <strong>tidak ada pembaruan</strong> bila laporan melewati 3× interval.</p>
        <div id="form-error" class="form-error" hidden></div>
        <div class="dialog-actions"><button id="cancel-dialog" class="button button-light" type="button">Batal</button><button class="button button-dark" type="submit">Simpan site</button></div>
    </form>
</dialog>
</body>
</html>
