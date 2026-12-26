<?php
declare(strict_types=1);

/**
 * WebsiteFull CMS — Portal Berita
 * Front controller tampilan publik.
 */

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

if (!config()) {
    header('Location: ' . url('install.php'));
    exit;
}

$route = trim((string)($_GET['route'] ?? ''), '/');
$segments = $route === '' ? [] : explode('/', $route);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = max(3, (int)setting('posts_per_page', '9'));

/* ------------------------------ Aksi POST ------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($route === 'newsletter') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Alamat email tidak valid.');
        } else {
            $exists = fetch_value('SELECT COUNT(*) FROM subscribers WHERE email = ?', [$email]);
            if ($exists) {
                flash('success', 'Email Anda sudah terdaftar di newsletter kami.');
            } else {
                q('INSERT INTO subscribers (email) VALUES (?)', [$email]);
                flash('success', 'Terima kasih! Anda berhasil berlangganan newsletter.');
            }
        }
        redirect($_SERVER['HTTP_REFERER'] ?? '');
    }

    if ($route === 'kontak') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $content = trim((string)($_POST['content'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $content === '') {
            flash('error', 'Mohon lengkapi nama, email yang valid, dan isi pesan.');
        } else {
            q('INSERT INTO messages (name, email, subject, content) VALUES (?,?,?,?)',
              [$name, $email, $subject, $content]);
            flash('success', 'Pesan Anda terkirim. Redaksi akan membalas melalui email.');
        }
        redirect('kontak');
    }

    if (($segments[0] ?? '') === 'artikel' && isset($segments[1]) && ($_POST['action'] ?? '') === 'comment') {
        $article = get_article_by_slug($segments[1]);
        if (!$article || setting('comments_enabled') !== '1') {
            http_response_code(404);
            exit('Artikel tidak ditemukan.');
        }
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $website = trim((string)($_POST['website'] ?? ''));
        $content = trim((string)($_POST['content'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $content === '') {
            flash('error', 'Mohon lengkapi nama, email yang valid, dan isi komentar.');
        } elseif (!empty($_POST['website_hp'])) {
            // Honeypot anti-spam: bot mengisi field tersembunyi.
            flash('success', 'Komentar Anda terkirim.');
        } else {
            $status = setting('comments_moderation') === '1' ? 'pending' : 'approved';
            q('INSERT INTO comments (article_id, name, email, website, content, status) VALUES (?,?,?,?,?,?)',
              [$article['id'], $name, $email, $website ?: null, $content, $status]);
            flash('success', $status === 'pending'
                ? 'Komentar terkirim dan menunggu moderasi redaksi.'
                : 'Komentar Anda berhasil diterbitkan.');
        }
        redirect('artikel/' . $article['slug'] . '#komentar');
    }
}

/* ------------------------------ Halaman ------------------------------ */

function render_listing(string $title, string $subtitle, array $options, int $page, int $perPage, string $baseUrl): void
{
    $total = count_articles($options);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $articles = get_articles($options + [
        'limit' => $perPage,
        'offset' => ($page - 1) * $perPage,
    ]);
    render_header(['title' => $title . ' — ' . setting('site_name'), 'description' => $subtitle]);
    ?>
    <div class="page-head">
        <h1><?= e($title) ?></h1>
        <?php if ($subtitle): ?><p><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <div class="content-layout">
        <div>
            <?php if (!$articles): ?>
                <div class="empty-state">
                    <div class="big">🗞️</div>
                    <p>Belum ada berita di sini. Silakan kembali lagi nanti.</p>
                </div>
            <?php else: ?>
                <div class="list-stack">
                    <?php foreach ($articles as $article) article_card($article, 'compact'); ?>
                </div>
                <?= pagination_html($page, $totalPages, $baseUrl) ?>
            <?php endif; ?>
        </div>
        <?php sidebar(); ?>
    </div>
    <?php
    render_footer();
}

// Beranda
if ($route === '') {
    $featured = get_articles(['featured' => true, 'limit' => 5]);
    if (count($featured) < 5) {
        $ids = array_column($featured, 'id');
        foreach (get_articles(['limit' => 8]) as $extra) {
            if (!in_array($extra['id'], $ids)) {
                $featured[] = $extra;
            }
            if (count($featured) >= 5) break;
        }
    }
    $latest = get_articles(['limit' => 9]);
    $categories = get_categories(true);

    render_header();
    if ($featured) {
        $hero = $featured[0];
        ?>
        <section class="hero-band">
            <img class="hero-band-bg" src="<?= e(article_image($hero)) ?>" alt="">
            <div class="hero-band-shade"></div>
            <div class="container hero-band-inner">
                <div>
                    <span class="hero-eyebrow">Berita Utama<?= !empty($hero['category_name']) ? ' · ' . e($hero['category_name']) : '' ?></span>
                    <h1><?= e($hero['title']) ?></h1>
                    <p class="hero-excerpt"><?= e($hero['excerpt'] ?: excerpt($hero['content'], 180)) ?></p>
                    <div class="hero-meta">
                        <span>Oleh <?= e($hero['author_name'] ?? 'Redaksi') ?></span>
                        <span><?= e(time_ago($hero['published_at'])) ?></span>
                    </div>
                    <a class="btn hero-cta" href="<?= e(article_url($hero)) ?>">Baca Berita Utama <span aria-hidden="true">&rarr;</span></a>
                </div>
                <div class="hero-slide-card" data-slideshow>
                    <?php foreach ($featured as $i => $slide): ?>
                    <a class="slide<?= $i === 0 ? ' active' : '' ?>" href="<?= e(article_url($slide)) ?>">
                        <img src="<?= e(article_image($slide)) ?>" alt="<?= e($slide['title']) ?>">
                        <span class="hero-slide-caption">
                            <small><?= e($slide['category_name'] ?? 'Berita') ?> · <?= e(time_ago($slide['published_at'])) ?></small>
                            <strong><?= e($slide['title']) ?></strong>
                        </span>
                    </a>
                    <?php endforeach; ?>
                    <span class="slide-dots" role="tablist" aria-label="Berita pilihan">
                        <?php foreach ($featured as $i => $slide): ?>
                        <button type="button" class="<?= $i === 0 ? 'active' : '' ?>" aria-label="Slide <?= $i + 1 ?>"></button>
                        <?php endforeach; ?>
                    </span>
                </div>
            </div>
        </section>
        <form class="search-card" action="<?= e(url('cari')) ?>" method="get" role="search">
            <div>
                <label for="homeSearch">Temukan berita yang Anda cari</label>
                <div class="field">
                    <input id="homeSearch" type="search" name="q" placeholder="Kata kunci, topik, atau peristiwa…">
                </div>
            </div>
            <button type="submit" class="btn">Cari Berita &rarr;</button>
            <div class="category-chips" style="grid-column:1/-1">
                <?php foreach (array_slice($categories, 0, 8) as $category): ?>
                <a href="<?= e(url('kategori/' . $category['slug'])) ?>"><?= e($category['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </form>
        <?php
    }
    ?>
    <div class="content-layout">
        <div>
            <div class="section-head">
                <div><span class="eyebrow">Kabar Terkini</span><h2>Berita Terbaru</h2></div>
                <a href="<?= e(url('arsip')) ?>">Lihat Semua &raquo;</a>
            </div>
            <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(280px,1fr))">
                <?php foreach ($latest as $article) article_card($article); ?>
            </div>
        </div>
        <?php sidebar(); ?>
    </div>
    <?php
    $bandIndex = 0;
    foreach (array_slice($categories, 0, 4) as $category) {
        $items = get_articles(['category_id' => $category['id'], 'limit' => 3]);
        if (!$items) continue;
        $bandIndex++;
        if ($bandIndex % 2 === 1) {
            echo '<section class="section-band"><div class="container">';
        }
        ?>
        <div class="section-head">
            <div><span class="eyebrow">Rubrik</span><h2><?= e($category['name']) ?></h2></div>
            <a href="<?= e(url('kategori/' . $category['slug'])) ?>">Semua <?= e($category['name']) ?> &raquo;</a>
        </div>
        <div class="grid">
            <?php foreach ($items as $article) article_card($article); ?>
        </div>
        <?php
        if ($bandIndex % 2 === 1) {
            echo '</div></section>';
        }
    }
    ?>
    <section class="cta-banner">
        <div>
            <span class="hero-eyebrow">Newsletter</span>
            <h2>Berita terpenting, langsung ke email Anda</h2>
            <p>Satu ringkasan pilihan redaksi setiap pagi. Tanpa spam, berhenti kapan saja.</p>
        </div>
        <form class="newsletter-form" action="<?= e(url('newsletter')) ?>" method="post">
            <?= csrf_field() ?>
            <input type="email" name="email" placeholder="Alamat email Anda" required aria-label="Alamat email">
            <button type="submit">Berlangganan</button>
        </form>
    </section>
    <?php
    render_footer();
    exit;
}

// Artikel tunggal
if (($segments[0] ?? '') === 'artikel' && isset($segments[1])) {
    $article = get_article_by_slug($segments[1]);
    if (!$article) {
        http_response_code(404);
        render_header(['title' => 'Tidak Ditemukan — ' . setting('site_name')]);
        echo '<div class="empty-state"><div class="big">🔍</div><h1>Berita tidak ditemukan</h1>'
           . '<p>Berita yang Anda cari mungkin sudah dipindahkan atau dihapus.</p>'
           . '<p><a class="btn" href="' . e(url('')) . '">Kembali ke Beranda</a></p></div>';
        render_footer();
        exit;
    }
    q('UPDATE articles SET views = views + 1 WHERE id = ?', [$article['id']]);
    $article['views']++;
    $tags = get_article_tags((int)$article['id']);
    $related = get_articles([
        'category_id' => $article['category_id'],
        'exclude_id' => $article['id'],
        'limit' => 3,
    ]);
    $prev = fetch_one(ARTICLE_SELECT . ' WHERE ' . published_where()
        . ' AND a.published_at < ? ORDER BY a.published_at DESC LIMIT 1', [$article['published_at']]);
    $next = fetch_one(ARTICLE_SELECT . ' WHERE ' . published_where()
        . ' AND a.published_at > ? ORDER BY a.published_at ASC LIMIT 1', [$article['published_at']]);
    $comments = fetch_all(
        "SELECT * FROM comments WHERE article_id = ? AND status = 'approved' ORDER BY created_at ASC",
        [$article['id']]);
    $shareUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
        . ($_SERVER['HTTP_HOST'] ?? 'localhost') . article_url($article);

    render_header([
        'title' => ($article['seo_title'] ?: $article['title']) . ' — ' . setting('site_name'),
        'description' => $article['seo_description'] ?: ($article['excerpt'] ?: excerpt($article['content'], 160)),
        'canonical' => $shareUrl,
        'image' => article_image($article),
        'og_type' => 'article',
        'json_ld' => [
            '@context' => 'https://schema.org',
            '@type' => 'NewsArticle',
            'headline' => $article['title'],
            'description' => $article['excerpt'] ?: excerpt($article['content'], 160),
            'datePublished' => date('c', strtotime($article['published_at'])),
            'dateModified' => date('c', strtotime($article['updated_at'] ?? $article['published_at'])),
            'author' => ['@type' => 'Person', 'name' => $article['author_name'] ?? 'Redaksi'],
            'publisher' => ['@type' => 'Organization', 'name' => setting('site_name')],
        ],
    ]);
    ?>
    <nav class="breadcrumb">
        <a href="<?= e(url('')) ?>">Beranda</a> &rsaquo;
        <?php if (!empty($article['category_name'])): ?>
        <a href="<?= e(url('kategori/' . $article['category_slug'])) ?>"><?= e($article['category_name']) ?></a> &rsaquo;
        <?php endif; ?>
        <span><?= e(excerpt($article['title'], 60)) ?></span>
    </nav>
    <div class="content-layout">
        <article>
            <div class="article-head">
                <?php if (!empty($article['category_name'])): ?>
                <a class="badge" href="<?= e(url('kategori/' . $article['category_slug'])) ?>"><?= e($article['category_name']) ?></a>
                <?php endif; ?>
                <h1><?= e($article['title']) ?></h1>
                <?php if ($article['excerpt']): ?>
                <p class="article-lead"><?= e($article['excerpt']) ?></p>
                <?php endif; ?>
            </div>
            <div class="byline">
                <div class="author-box">
                    <?php if (!empty($article['author_avatar'])): ?>
                    <img class="avatar" src="<?= e(str_starts_with($article['author_avatar'], 'http') ? $article['author_avatar'] : url($article['author_avatar'])) ?>" alt="<?= e($article['author_name']) ?>">
                    <?php else: ?>
                    <span class="avatar"><?= e(mb_strtoupper(mb_substr($article['author_name'] ?? 'R', 0, 1))) ?></span>
                    <?php endif; ?>
                    <div>
                        <a href="<?= e(url('penulis/' . $article['author_username'])) ?>"><strong><?= e($article['author_name'] ?? 'Redaksi') ?></strong></a>
                        <small><?= e(format_date($article['published_at'], true)) ?> · <?= reading_time($article['content']) ?> menit baca · 👁 <?= number_format((int)$article['views'], 0, ',', '.') ?></small>
                    </div>
                </div>
                <div class="share-buttons">
                    <a target="_blank" rel="noopener" href="https://wa.me/?text=<?= urlencode($article['title'] . ' ' . $shareUrl) ?>">WhatsApp</a>
                    <a target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($shareUrl) ?>">Facebook</a>
                    <a target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?= urlencode($article['title']) ?>&url=<?= urlencode($shareUrl) ?>">X</a>
                    <a target="_blank" rel="noopener" href="https://t.me/share/url?url=<?= urlencode($shareUrl) ?>&text=<?= urlencode($article['title']) ?>">Telegram</a>
                    <button type="button" data-copy-link="<?= e($shareUrl) ?>">Salin Tautan</button>
                </div>
            </div>
            <figure class="article-figure">
                <img src="<?= e(article_image($article)) ?>" alt="<?= e($article['title']) ?>">
                <?php if ($article['image_caption']): ?>
                <figcaption><?= e($article['image_caption']) ?></figcaption>
                <?php endif; ?>
            </figure>
            <div class="article-content">
                <?= sanitize_html($article['content']) ?>
            </div>

            <?php if ($tags): ?>
            <div class="article-tags">
                <strong>Topik:</strong>
                <?php foreach ($tags as $tag): ?>
                <a href="<?= e(url('tag/' . $tag['slug'])) ?>">#<?= e($tag['name']) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <nav class="prev-next">
                <?php if ($prev): ?>
                <a href="<?= e(article_url($prev)) ?>"><small>&laquo; Berita Sebelumnya</small><br><?= e($prev['title']) ?></a>
                <?php else: ?><span></span><?php endif; ?>
                <?php if ($next): ?>
                <a class="next" href="<?= e(article_url($next)) ?>"><small>Berita Berikutnya &raquo;</small><br><?= e($next['title']) ?></a>
                <?php endif; ?>
            </nav>

            <section class="comments" id="komentar">
                <div class="section-head"><h2>Komentar (<?= count($comments) ?>)</h2></div>
                <?php foreach ($comments as $comment): ?>
                <div class="comment">
                    <div class="comment-head">
                        <strong><?= e($comment['name']) ?></strong>
                        <small><?= e(time_ago($comment['created_at'])) ?></small>
                    </div>
                    <p><?= nl2br(e($comment['content'])) ?></p>
                </div>
                <?php endforeach; ?>
                <?php if (setting('comments_enabled') === '1'): ?>
                <form class="form-card" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="comment">
                    <h3 style="margin-top:0">Tulis Komentar</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nama *</label>
                            <input type="text" name="name" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label>Email * <small>(tidak ditampilkan)</small></label>
                            <input type="email" name="email" required maxlength="160">
                        </div>
                    </div>
                    <input type="text" name="website_hp" tabindex="-1" autocomplete="off"
                           style="position:absolute;left:-9999px" aria-hidden="true">
                    <div class="form-group">
                        <label>Komentar *</label>
                        <textarea name="content" rows="4" required maxlength="2000"
                                  placeholder="Sampaikan pendapat Anda dengan santun…"></textarea>
                    </div>
                    <button class="btn" type="submit">Kirim Komentar</button>
                </form>
                <?php endif; ?>
            </section>
        </article>
        <?php sidebar(); ?>
    </div>

    <?php if ($related): ?>
    <div class="section-head"><div><span class="eyebrow">Baca Juga</span><h2>Berita Terkait</h2></div></div>
    <div class="grid">
        <?php foreach ($related as $item) article_card($item); ?>
    </div>
    <?php endif; ?>
    <?php
    render_footer();
    exit;
}

// Kategori
if (($segments[0] ?? '') === 'kategori' && isset($segments[1])) {
    $category = fetch_one('SELECT * FROM categories WHERE slug = ?', [$segments[1]]);
    if (!$category) {
        http_response_code(404);
        render_listing('Kategori Tidak Ditemukan', '', ['category_id' => -1], 1, $perPage, url(''));
        exit;
    }
    render_listing(
        $category['name'],
        $category['description'] ?: 'Berita terbaru seputar ' . $category['name'] . '.',
        ['category_id' => $category['id']],
        $page, $perPage, url('kategori/' . $category['slug']));
    exit;
}

// Tag
if (($segments[0] ?? '') === 'tag' && isset($segments[1])) {
    $tag = fetch_one('SELECT * FROM tags WHERE slug = ?', [$segments[1]]);
    if (!$tag) {
        http_response_code(404);
        render_listing('Topik Tidak Ditemukan', '', ['tag_id' => -1], 1, $perPage, url(''));
        exit;
    }
    render_listing('#' . $tag['name'], 'Semua berita dengan topik ' . $tag['name'] . '.',
        ['tag_id' => $tag['id']], $page, $perPage, url('tag/' . $tag['slug']));
    exit;
}

// Penulis
if (($segments[0] ?? '') === 'penulis' && isset($segments[1])) {
    $author = fetch_one('SELECT * FROM users WHERE username = ?', [$segments[1]]);
    if (!$author) {
        http_response_code(404);
        render_listing('Penulis Tidak Ditemukan', '', ['author_id' => -1], 1, $perPage, url(''));
        exit;
    }
    render_listing($author['name'], $author['bio'] ?: 'Jurnalis ' . setting('site_name') . '.',
        ['author_id' => $author['id']], $page, $perPage, url('penulis/' . $author['username']));
    exit;
}

// Pencarian
if ($route === 'cari') {
    $query = trim((string)($_GET['q'] ?? ''));
    render_listing(
        $query === '' ? 'Pencarian' : 'Hasil pencarian: “' . $query . '”',
        $query === '' ? 'Ketik kata kunci pada kotak pencarian di atas.' : '',
        $query === '' ? ['category_id' => -1] : ['search' => $query],
        $page, $perPage, url('cari') . '?q=' . urlencode($query));
    exit;
}

// Arsip semua berita
if ($route === 'arsip') {
    render_listing('Arsip Berita', 'Seluruh berita yang telah diterbitkan, dari yang terbaru.',
        [], $page, $perPage, url('arsip'));
    exit;
}

// Halaman statis
if (($segments[0] ?? '') === 'halaman' && isset($segments[1])) {
    $staticPage = fetch_one(
        "SELECT * FROM pages WHERE slug = ? AND status = 'published'", [$segments[1]]);
    if (!$staticPage) {
        http_response_code(404);
        render_header(['title' => 'Tidak Ditemukan — ' . setting('site_name')]);
        echo '<div class="empty-state"><div class="big">📄</div><h1>Halaman tidak ditemukan</h1></div>';
        render_footer();
        exit;
    }
    render_header(['title' => $staticPage['title'] . ' — ' . setting('site_name')]);
    ?>
    <div class="content-layout">
        <article>
            <div class="page-head"><h1><?= e($staticPage['title']) ?></h1></div>
            <div class="article-content"><?= sanitize_html($staticPage['content']) ?></div>
        </article>
        <?php sidebar(); ?>
    </div>
    <?php
    render_footer();
    exit;
}

// Kontak
if ($route === 'kontak') {
    render_header(['title' => 'Kontak — ' . setting('site_name')]);
    ?>
    <div class="page-head">
        <h1>Hubungi Redaksi</h1>
        <p>Kirimkan informasi, rilis, hak jawab, atau pertanyaan kepada kami.</p>
    </div>
    <div class="content-layout">
        <form class="form-card" method="post">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group">
                    <label>Nama *</label>
                    <input type="text" name="name" required maxlength="100">
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" required maxlength="160">
                </div>
            </div>
            <div class="form-group">
                <label>Subjek</label>
                <input type="text" name="subject" maxlength="200" placeholder="Mis. Hak jawab / info liputan">
            </div>
            <div class="form-group">
                <label>Pesan *</label>
                <textarea name="content" rows="7" required maxlength="5000"></textarea>
            </div>
            <button class="btn" type="submit">Kirim Pesan</button>
        </form>
        <aside class="sidebar">
            <section class="widget">
                <h3 class="widget-title">Redaksi</h3>
                <?php if (setting('contact_address')): ?><p>📍 <?= nl2br(e(setting('contact_address'))) ?></p><?php endif; ?>
                <?php if (setting('contact_email')): ?><p>✉️ <?= e(setting('contact_email')) ?></p><?php endif; ?>
                <?php if (setting('contact_phone')): ?><p>📞 <?= e(setting('contact_phone')) ?></p><?php endif; ?>
            </section>
        </aside>
    </div>
    <?php
    render_footer();
    exit;
}

// 404
http_response_code(404);
render_header(['title' => 'Tidak Ditemukan — ' . setting('site_name')]);
echo '<div class="empty-state"><div class="big">🗞️</div><h1>Halaman tidak ditemukan</h1>'
   . '<p><a class="btn" href="' . e(url('')) . '">Kembali ke Beranda</a></p></div>';
render_footer();
