<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

if (!config()) {
    http_response_code(503);
    exit('Belum terpasang.');
}

$base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'localhost');

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc><?= e($base . url('')) ?></loc><priority>1.0</priority></url>
    <?php foreach (get_categories() as $category): ?>
    <url><loc><?= e($base . url('kategori/' . $category['slug'])) ?></loc><priority>0.8</priority></url>
    <?php endforeach; ?>
    <?php foreach (fetch_all("SELECT slug, updated_at FROM pages WHERE status='published'") as $staticPage): ?>
    <url>
        <loc><?= e($base . url('halaman/' . $staticPage['slug'])) ?></loc>
        <lastmod><?= date('Y-m-d', strtotime($staticPage['updated_at'])) ?></lastmod>
        <priority>0.5</priority>
    </url>
    <?php endforeach; ?>
    <?php foreach (get_articles(['limit' => 1000]) as $article): ?>
    <url>
        <loc><?= e($base . article_url($article)) ?></loc>
        <lastmod><?= date('Y-m-d', strtotime($article['updated_at'] ?? $article['published_at'])) ?></lastmod>
        <priority>0.9</priority>
    </url>
    <?php endforeach; ?>
</urlset>
