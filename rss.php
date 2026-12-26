<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

if (!config()) {
    http_response_code(503);
    exit('Belum terpasang.');
}

$base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$articles = get_articles(['limit' => 20]);

header('Content-Type: application/rss+xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title><?= e(setting('site_name')) ?></title>
    <link><?= e($base . url('')) ?></link>
    <description><?= e(setting('site_description')) ?></description>
    <language>id-ID</language>
    <atom:link href="<?= e($base . url('rss.php')) ?>" rel="self" type="application/rss+xml"/>
    <?php foreach ($articles as $article): ?>
    <item>
        <title><?= e($article['title']) ?></title>
        <link><?= e($base . article_url($article)) ?></link>
        <guid isPermaLink="true"><?= e($base . article_url($article)) ?></guid>
        <description><?= e($article['excerpt'] ?: excerpt($article['content'], 250)) ?></description>
        <?php if (!empty($article['category_name'])): ?>
        <category><?= e($article['category_name']) ?></category>
        <?php endif; ?>
        <pubDate><?= date('r', strtotime($article['published_at'])) ?></pubDate>
    </item>
    <?php endforeach; ?>
</channel>
</rss>
