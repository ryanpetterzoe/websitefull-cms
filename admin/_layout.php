<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

function admin_header(string $title, string $active = ''): array
{
    $user = require_login();
    $pendingComments = (int)fetch_value("SELECT COUNT(*) FROM comments WHERE status = 'pending'");
    $unreadMessages = (int)fetch_value('SELECT COUNT(*) FROM messages WHERE is_read = 0');
    $menu = [
        ['index.php', '📊 Dasbor', 'dashboard'],
        ['index.php?page=articles', '📰 Artikel', 'articles'],
        ['index.php?page=article-edit', '✍️ Tulis Artikel', 'article-edit'],
        ['index.php?page=categories', '🗂️ Kategori', 'categories'],
        ['index.php?page=tags', '🏷️ Tag', 'tags'],
        ['index.php?page=pages', '📄 Halaman', 'pages'],
        ['index.php?page=comments', '💬 Komentar' . ($pendingComments ? " ({$pendingComments})" : ''), 'comments'],
        ['index.php?page=media', '🖼️ Media', 'media'],
    ];
    $adminMenu = [
        ['index.php?page=users', '👥 Pengguna', 'users'],
        ['index.php?page=subscribers', '✉️ Newsletter', 'subscribers'],
        ['index.php?page=messages', '📥 Pesan Masuk' . ($unreadMessages ? " ({$unreadMessages})" : ''), 'messages'],
        ['index.php?page=settings', '⚙️ Pengaturan', 'settings'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — Admin <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="../assets/css/admin.css">
<style>:root{--primary:<?= e(preg_match('/^#[0-9a-fA-F]{6}$/', setting('primary_color')) ? setting('primary_color') : '#0891b2') ?>}</style>
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <div class="brand">
            <strong><?= e(setting('site_name')) ?></strong>
            <small>Panel Redaksi</small>
        </div>
        <nav>
            <?php foreach ($menu as [$href, $label, $key]): ?>
            <a href="<?= e($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($user['role'] === 'admin'): ?>
            <div class="nav-label">Administrasi</div>
            <?php foreach ($adminMenu as [$href, $label, $key]): ?>
            <a href="<?= e($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php endif; ?>
            <div class="nav-label">Lainnya</div>
            <a href="../" target="_blank">🌐 Lihat Website</a>
            <a href="index.php?page=profile">👤 Profil Saya</a>
            <a href="logout.php">🚪 Keluar</a>
        </nav>
    </aside>
    <main class="admin-main">
        <div class="admin-topbar">
            <h1><?= e($title) ?></h1>
            <span class="user-chip"><?= e($user['name']) ?> · <?= e(role_label($user['role'])) ?></span>
        </div>
        <?php foreach (take_flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endforeach; ?>
    <?php
    return $user;
}

function admin_footer(): void
{
    echo '</main></div></body></html>';
}

function handle_upload(array $file, int $userId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Unggahan gagal. Periksa ukuran file dan coba lagi.');
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran gambar maksimal 5 MB.');
    }
    $mime = mime_content_type($file['tmp_name']) ?: '';
    $extensions = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif',
        'image/webp' => 'webp', 'image/svg+xml' => 'svg',
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, GIF, WebP, atau SVG.');
    }
    $dir = ROOT_PATH . '/uploads/' . date('Y/m');
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('Folder uploads tidak dapat dibuat. Periksa izin folder.');
    }
    $filename = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extensions[$mime];
    $relative = 'uploads/' . date('Y/m') . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], ROOT_PATH . '/' . $relative)) {
        throw new RuntimeException('Gagal menyimpan file. Pastikan folder uploads dapat ditulis.');
    }
    q('INSERT INTO media (filename, filepath, mime_type, size, uploaded_by) VALUES (?,?,?,?,?)',
      [$filename, $relative, $mime, (int)$file['size'], $userId]);
    return $relative;
}
