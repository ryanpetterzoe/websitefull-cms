<?php
declare(strict_types=1);

/** Template tampilan publik: header, footer, dan kartu artikel. */

function render_header(array $meta = []): void
{
    $siteName = setting('site_name');
    $title = $meta['title'] ?? $siteName . ' — ' . setting('site_tagline');
    $description = $meta['description'] ?? setting('site_description');
    $canonical = $meta['canonical'] ?? '';
    $ogImage = $meta['image'] ?? '';
    $categories = get_categories();
    $breaking = get_articles(['breaking' => true, 'limit' => 5]);
    if (!$breaking) {
        $breaking = get_articles(['limit' => 5]);
    }
    $primary = preg_match('/^#[0-9a-fA-F]{6}$/', setting('primary_color'))
        ? setting('primary_color') : '#c0392b';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
<meta property="og:type" content="<?= e($meta['og_type'] ?? 'website') ?>">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<?php if ($ogImage): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?>" href="<?= e(url('rss.php')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script>
/* Terapkan tema sebelum halaman digambar agar tidak berkedip. */
(function(){var t=localStorage.getItem('wf-theme');
if(t==='dark'||(!t&&window.matchMedia('(prefers-color-scheme: dark)').matches)){
document.documentElement.classList.add('dark');}})();
</script>
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<style>:root{--primary:<?= e($primary) ?>}</style>
<?php if (!empty($meta['json_ld'])): ?>
<script type="application/ld+json"><?= json_encode($meta['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
</head>
<body>
<header class="site-header">
    <div class="topbar">
        <div class="container topbar-inner">
            <span><?= e(format_date(date('Y-m-d H:i:s'))) ?></span>
            <span class="topbar-links">
                <a href="<?= e(url('halaman/tentang-kami')) ?>">Tentang Kami</a>
                <a href="<?= e(url('halaman/redaksi')) ?>">Redaksi</a>
                <a href="<?= e(url('kontak')) ?>">Kontak</a>
                <a href="<?= e(url('admin/')) ?>">Masuk</a>
                <button type="button" id="themeToggle" class="theme-toggle" aria-label="Mode gelap/terang">🌙</button>
            </span>
        </div>
    </div>
    <div class="container masthead">
        <a class="logo" href="<?= e(url('')) ?>">
            <span class="logo-mark"><?= e(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span>
            <span class="logo-text"><?= e($siteName) ?><small><?= e(setting('site_tagline')) ?></small></span>
        </a>
        <form class="search-form" action="<?= e(url('cari')) ?>" method="get" role="search">
            <input type="search" name="q" placeholder="Cari berita…" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Cari berita">
            <button type="submit" aria-label="Cari">🔍</button>
        </form>
    </div>
    <nav class="main-nav" aria-label="Kategori berita">
        <div class="container nav-inner">
            <button type="button" class="nav-toggle" id="navToggle" aria-label="Buka menu">☰</button>
            <ul id="navMenu">
                <li><a href="<?= e(url('')) ?>">Beranda</a></li>
                <?php foreach ($categories as $category): ?>
                <li><a href="<?= e(url('kategori/' . $category['slug'])) ?>"><?= e($category['name']) ?></a></li>
                <?php endforeach; ?>
                <li><a href="<?= e(url('arsip')) ?>">Arsip</a></li>
            </ul>
        </div>
    </nav>
    <?php if ($breaking): ?>
    <div class="ticker">
        <div class="container ticker-inner">
            <span class="ticker-label">TERKINI</span>
            <div class="ticker-track">
                <?php foreach ($breaking as $item): ?>
                <a href="<?= e(article_url($item)) ?>"><?= e($item['title']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</header>
<main class="container main-content">
<?php foreach (take_flashes() as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endforeach; ?>
<?php
}

function render_footer(): void
{
    $categories = get_categories(true);
    $pages = fetch_all("SELECT title, slug FROM pages WHERE status = 'published' ORDER BY title");
    ?>
</main>
<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <h3><?= e(setting('site_name')) ?></h3>
            <p><?= e(setting('footer_text') ?: setting('site_description')) ?></p>
            <p class="social-links">
                <?php foreach (['facebook'=>'Facebook','instagram'=>'Instagram','twitter'=>'X / Twitter','youtube'=>'YouTube'] as $key => $label): ?>
                    <?php if (setting($key)): ?><a href="<?= e(setting($key)) ?>" target="_blank" rel="noopener"><?= e($label) ?></a><?php endif; ?>
                <?php endforeach; ?>
            </p>
        </div>
        <div>
            <h4>Kategori</h4>
            <ul>
                <?php foreach (array_slice($categories, 0, 8) as $category): ?>
                <li><a href="<?= e(url('kategori/' . $category['slug'])) ?>"><?= e($category['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h4>Informasi</h4>
            <ul>
                <?php foreach ($pages as $page): ?>
                <li><a href="<?= e(url('halaman/' . $page['slug'])) ?>"><?= e($page['title']) ?></a></li>
                <?php endforeach; ?>
                <li><a href="<?= e(url('kontak')) ?>">Kontak</a></li>
                <li><a href="<?= e(url('rss.php')) ?>">RSS Feed</a></li>
                <li><a href="<?= e(url('sitemap.php')) ?>">Sitemap</a></li>
            </ul>
        </div>
        <div>
            <h4>Newsletter</h4>
            <p>Dapatkan ringkasan berita pilihan langsung ke email Anda.</p>
            <form action="<?= e(url('newsletter')) ?>" method="post" class="newsletter-form">
                <?= csrf_field() ?>
                <input type="email" name="email" placeholder="Alamat email" required>
                <button type="submit">Berlangganan</button>
            </form>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container">
            &copy; <?= date('Y') ?> <?= e(setting('site_name')) ?>. Seluruh hak cipta dilindungi.
        </div>
    </div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
<?php
}

function article_card(array $article, string $variant = ''): void
{
    ?>
    <article class="card <?= e($variant) ?>">
        <a class="card-thumb" href="<?= e(article_url($article)) ?>">
            <img src="<?= e(article_image($article)) ?>" alt="<?= e($article['title']) ?>" loading="lazy">
            <?php if (!empty($article['category_name'])): ?>
            <span class="badge"><?= e($article['category_name']) ?></span>
            <?php endif; ?>
        </a>
        <div class="card-body">
            <h3><a href="<?= e(article_url($article)) ?>"><?= e($article['title']) ?></a></h3>
            <?php if ($variant !== 'compact'): ?>
            <p><?= e($article['excerpt'] ?: excerpt($article['content'], 130)) ?></p>
            <?php endif; ?>
            <div class="meta">
                <span><?= e($article['author_name'] ?? 'Redaksi') ?></span>
                <span><?= e(time_ago($article['published_at'])) ?></span>
                <span>👁 <?= number_format((int)$article['views'], 0, ',', '.') ?></span>
            </div>
        </div>
    </article>
    <?php
}

function sidebar(): void
{
    $popular = get_articles(['order' => 'popular', 'limit' => 5]);
    $tags = get_popular_tags(15);
    $categories = get_categories(true);
    ?>
    <aside class="sidebar">
        <section class="widget">
            <h3 class="widget-title">Terpopuler</h3>
            <ol class="popular-list">
                <?php foreach ($popular as $i => $article): ?>
                <li>
                    <span class="rank"><?= $i + 1 ?></span>
                    <div>
                        <a href="<?= e(article_url($article)) ?>"><?= e($article['title']) ?></a>
                        <small><?= e($article['category_name'] ?? '') ?> · <?= e(time_ago($article['published_at'])) ?></small>
                    </div>
                </li>
                <?php endforeach; ?>
            </ol>
        </section>
        <section class="widget">
            <h3 class="widget-title">Kategori</h3>
            <ul class="category-list">
                <?php foreach ($categories as $category): ?>
                <li>
                    <a href="<?= e(url('kategori/' . $category['slug'])) ?>"><?= e($category['name']) ?></a>
                    <span><?= (int)$category['article_count'] ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php if ($tags): ?>
        <section class="widget">
            <h3 class="widget-title">Topik Hangat</h3>
            <div class="tag-cloud">
                <?php foreach ($tags as $tag): ?>
                <a href="<?= e(url('tag/' . $tag['slug'])) ?>">#<?= e($tag['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        <section class="widget widget-newsletter">
            <h3 class="widget-title">Newsletter</h3>
            <p>Berita pilihan setiap pagi, tanpa spam.</p>
            <form action="<?= e(url('newsletter')) ?>" method="post" class="newsletter-form">
                <?= csrf_field() ?>
                <input type="email" name="email" placeholder="Alamat email" required>
                <button type="submit">Berlangganan</button>
            </form>
        </section>
    </aside>
    <?php
}
