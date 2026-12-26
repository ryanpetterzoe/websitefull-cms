<?php
declare(strict_types=1);

/** Panel redaksi WebsiteFull CMS. */

require_once __DIR__ . '/_layout.php';

if (!config()) {
    header('Location: ../install.php');
    exit;
}

$user = require_login();
$page = (string)($_GET['page'] ?? 'dashboard');
$isAdmin = $user['role'] === 'admin';
$canEditAll = in_array($user['role'], ['admin', 'editor'], true);

/* ------------------------------ Aksi ------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        // Simpan artikel (tulis / sunting)
        if ($action === 'save_article') {
            $id = (int)($_POST['id'] ?? 0);
            $existing = $id ? fetch_one('SELECT * FROM articles WHERE id = ?', [$id]) : null;
            if ($id && !$existing) throw new RuntimeException('Artikel tidak ditemukan.');
            if ($existing && !$canEditAll && (int)$existing['author_id'] !== (int)$user['id']) {
                throw new RuntimeException('Anda hanya dapat menyunting artikel sendiri.');
            }
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') throw new RuntimeException('Judul artikel wajib diisi.');
            $slug = slugify(trim((string)($_POST['slug'] ?? '')) ?: $title);
            $slug = unique_slug('articles', $slug, $id ?: null);
            $content = sanitize_html((string)($_POST['content'] ?? ''));
            $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true)
                ? $_POST['status'] : 'draft';
            $publishedAt = trim((string)($_POST['published_at'] ?? ''));
            $publishedAt = $publishedAt !== ''
                ? date('Y-m-d H:i:s', strtotime($publishedAt))
                : ($existing['published_at'] ?? date('Y-m-d H:i:s'));
            $image = trim((string)($_POST['featured_image'] ?? ''));
            $uploaded = handle_upload($_FILES['image_upload'] ?? [], (int)$user['id']);
            if ($uploaded) $image = $uploaded;

            $data = [
                $existing['author_id'] ?? $user['id'],
                (int)($_POST['category_id'] ?? 0) ?: null,
                $title, $slug,
                trim((string)($_POST['excerpt'] ?? '')) ?: excerpt($content, 200),
                $content, $image ?: null,
                trim((string)($_POST['image_caption'] ?? '')) ?: null,
                $status,
                isset($_POST['is_featured']) ? 1 : 0,
                isset($_POST['is_breaking']) ? 1 : 0,
                trim((string)($_POST['seo_title'] ?? '')) ?: null,
                trim((string)($_POST['seo_description'] ?? '')) ?: null,
                $publishedAt,
            ];
            if ($existing) {
                q('UPDATE articles SET author_id=?, category_id=?, title=?, slug=?, excerpt=?,
                   content=?, featured_image=?, image_caption=?, status=?, is_featured=?,
                   is_breaking=?, seo_title=?, seo_description=?, published_at=?,
                   updated_at=CURRENT_TIMESTAMP WHERE id=?', [...$data, $id]);
                $articleId = $id;
            } else {
                q('INSERT INTO articles (author_id, category_id, title, slug, excerpt, content,
                   featured_image, image_caption, status, is_featured, is_breaking,
                   seo_title, seo_description, published_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $data);
                $articleId = (int)db()->lastInsertId();
            }
            // Tag: pisahkan dengan koma, buat baru bila belum ada.
            q('DELETE FROM article_tag WHERE article_id = ?', [$articleId]);
            foreach (array_filter(array_map('trim', explode(',', (string)($_POST['tags'] ?? '')))) as $tagName) {
                $tagSlug = slugify($tagName);
                $tag = fetch_one('SELECT id FROM tags WHERE slug = ?', [$tagSlug]);
                if (!$tag) {
                    q('INSERT INTO tags (name, slug) VALUES (?,?)', [$tagName, $tagSlug]);
                    $tagId = (int)db()->lastInsertId();
                } else {
                    $tagId = (int)$tag['id'];
                }
                q('INSERT INTO article_tag (article_id, tag_id) VALUES (?,?)', [$articleId, $tagId]);
            }
            flash('success', $status === 'published'
                ? (strtotime($publishedAt) > time()
                    ? 'Artikel dijadwalkan terbit pada ' . format_date($publishedAt, true) . '.'
                    : 'Artikel berhasil diterbitkan.')
                : 'Artikel tersimpan sebagai draf.');
            redirect('admin/index.php?page=articles');
        }

        if ($action === 'delete_article') {
            $id = (int)($_POST['id'] ?? 0);
            $article = fetch_one('SELECT * FROM articles WHERE id = ?', [$id]);
            if ($article && ($canEditAll || (int)$article['author_id'] === (int)$user['id'])) {
                q('DELETE FROM article_tag WHERE article_id = ?', [$id]);
                q('DELETE FROM comments WHERE article_id = ?', [$id]);
                q('DELETE FROM articles WHERE id = ?', [$id]);
                flash('success', 'Artikel dihapus.');
            }
            redirect('admin/index.php?page=articles');
        }

        if ($action === 'save_category' && $canEditAll) {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') throw new RuntimeException('Nama kategori wajib diisi.');
            $slug = unique_slug('categories', slugify($_POST['slug'] ?: $name), $id ?: null);
            $values = [$name, $slug, trim((string)($_POST['description'] ?? '')),
                       (int)($_POST['sort_order'] ?? 0)];
            if ($id) {
                q('UPDATE categories SET name=?, slug=?, description=?, sort_order=? WHERE id=?',
                  [...$values, $id]);
            } else {
                q('INSERT INTO categories (name, slug, description, sort_order) VALUES (?,?,?,?)', $values);
            }
            flash('success', 'Kategori tersimpan.');
            redirect('admin/index.php?page=categories');
        }

        if ($action === 'delete_category' && $canEditAll) {
            $id = (int)($_POST['id'] ?? 0);
            q('UPDATE articles SET category_id = NULL WHERE category_id = ?', [$id]);
            q('DELETE FROM categories WHERE id = ?', [$id]);
            flash('success', 'Kategori dihapus. Artikel di dalamnya kini tanpa kategori.');
            redirect('admin/index.php?page=categories');
        }

        if ($action === 'save_tag' && $canEditAll) {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') throw new RuntimeException('Nama tag wajib diisi.');
            $slug = unique_slug('tags', slugify($_POST['slug'] ?: $name), $id ?: null);
            if ($id) {
                q('UPDATE tags SET name=?, slug=? WHERE id=?', [$name, $slug, $id]);
            } else {
                q('INSERT INTO tags (name, slug) VALUES (?,?)', [$name, $slug]);
            }
            flash('success', 'Tag tersimpan.');
            redirect('admin/index.php?page=tags');
        }

        if ($action === 'delete_tag' && $canEditAll) {
            $id = (int)($_POST['id'] ?? 0);
            q('DELETE FROM article_tag WHERE tag_id = ?', [$id]);
            q('DELETE FROM tags WHERE id = ?', [$id]);
            flash('success', 'Tag dihapus.');
            redirect('admin/index.php?page=tags');
        }

        if ($action === 'save_page' && $canEditAll) {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') throw new RuntimeException('Judul halaman wajib diisi.');
            $slug = unique_slug('pages', slugify($_POST['slug'] ?: $title), $id ?: null);
            $values = [$title, $slug, sanitize_html((string)($_POST['content'] ?? '')),
                       in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'published'];
            if ($id) {
                q('UPDATE pages SET title=?, slug=?, content=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?',
                  [...$values, $id]);
            } else {
                q('INSERT INTO pages (title, slug, content, status) VALUES (?,?,?,?)', $values);
            }
            flash('success', 'Halaman tersimpan.');
            redirect('admin/index.php?page=pages');
        }

        if ($action === 'delete_page' && $canEditAll) {
            q('DELETE FROM pages WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            flash('success', 'Halaman dihapus.');
            redirect('admin/index.php?page=pages');
        }

        if ($action === 'comment_status' && $canEditAll) {
            $status = in_array($_POST['status'] ?? '', ['approved', 'pending', 'spam'], true)
                ? $_POST['status'] : 'pending';
            q('UPDATE comments SET status = ? WHERE id = ?', [$status, (int)($_POST['id'] ?? 0)]);
            flash('success', 'Status komentar diperbarui.');
            redirect('admin/index.php?page=comments');
        }

        if ($action === 'delete_comment' && $canEditAll) {
            q('DELETE FROM comments WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            flash('success', 'Komentar dihapus.');
            redirect('admin/index.php?page=comments');
        }

        if ($action === 'upload_media') {
            $path = handle_upload($_FILES['media_upload'] ?? [], (int)$user['id']);
            if (!$path) throw new RuntimeException('Pilih file gambar terlebih dahulu.');
            flash('success', 'Media berhasil diunggah: ' . $path);
            redirect('admin/index.php?page=media');
        }

        if ($action === 'delete_media' && $canEditAll) {
            $media = fetch_one('SELECT * FROM media WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            if ($media) {
                $file = ROOT_PATH . '/' . $media['filepath'];
                if (is_file($file)) unlink($file);
                q('DELETE FROM media WHERE id = ?', [$media['id']]);
                flash('success', 'Media dihapus.');
            }
            redirect('admin/index.php?page=media');
        }

        if ($action === 'save_user' && $isAdmin) {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $username = slugify((string)($_POST['username'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $role = in_array($_POST['role'] ?? '', ['admin', 'editor', 'author'], true)
                ? $_POST['role'] : 'author';
            $password = (string)($_POST['password'] ?? '');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Nama dan email yang valid wajib diisi.');
            }
            $dupe = fetch_one('SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ?',
                              [$username, $email, $id]);
            if ($dupe) throw new RuntimeException('Username atau email sudah dipakai pengguna lain.');
            if ($id) {
                q('UPDATE users SET name=?, username=?, email=?, role=?, bio=? WHERE id=?',
                  [$name, $username, $email, $role, trim((string)($_POST['bio'] ?? '')), $id]);
                if ($password !== '') {
                    if (strlen($password) < 8) throw new RuntimeException('Kata sandi minimal 8 karakter.');
                    q('UPDATE users SET password = ? WHERE id = ?',
                      [password_hash($password, PASSWORD_DEFAULT), $id]);
                }
            } else {
                if (strlen($password) < 8) throw new RuntimeException('Kata sandi minimal 8 karakter.');
                q('INSERT INTO users (name, username, email, password, role, bio) VALUES (?,?,?,?,?,?)',
                  [$name, $username, $email, password_hash($password, PASSWORD_DEFAULT),
                   $role, trim((string)($_POST['bio'] ?? ''))]);
            }
            flash('success', 'Pengguna tersimpan.');
            redirect('admin/index.php?page=users');
        }

        if ($action === 'delete_user' && $isAdmin) {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)$user['id']) throw new RuntimeException('Anda tidak dapat menghapus akun sendiri.');
            q('UPDATE articles SET author_id = ? WHERE author_id = ?', [$user['id'], $id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
            flash('success', 'Pengguna dihapus. Artikelnya dialihkan ke akun Anda.');
            redirect('admin/index.php?page=users');
        }

        if ($action === 'delete_subscriber' && $isAdmin) {
            q('DELETE FROM subscribers WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            flash('success', 'Pelanggan newsletter dihapus.');
            redirect('admin/index.php?page=subscribers');
        }

        if ($action === 'message_read' && $isAdmin) {
            q('UPDATE messages SET is_read = 1 WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            redirect('admin/index.php?page=messages');
        }

        if ($action === 'delete_message' && $isAdmin) {
            q('DELETE FROM messages WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            flash('success', 'Pesan dihapus.');
            redirect('admin/index.php?page=messages');
        }

        if ($action === 'save_settings' && $isAdmin) {
            $keys = ['site_name','site_tagline','site_description','primary_color','contact_email',
                     'contact_phone','contact_address','facebook','instagram','twitter','youtube',
                     'posts_per_page','footer_text'];
            foreach ($keys as $key) {
                save_setting($key, trim((string)($_POST[$key] ?? '')));
            }
            save_setting('comments_enabled', isset($_POST['comments_enabled']) ? '1' : '0');
            save_setting('comments_moderation', isset($_POST['comments_moderation']) ? '1' : '0');
            flash('success', 'Pengaturan tersimpan.');
            redirect('admin/index.php?page=settings');
        }

        if ($action === 'save_profile') {
            $name = trim((string)($_POST['name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Nama dan email yang valid wajib diisi.');
            }
            $avatar = trim((string)($_POST['avatar'] ?? ''));
            $uploaded = handle_upload($_FILES['avatar_upload'] ?? [], (int)$user['id']);
            if ($uploaded) $avatar = $uploaded;
            q('UPDATE users SET name=?, email=?, bio=?, avatar=? WHERE id=?',
              [$name, $email, trim((string)($_POST['bio'] ?? '')), $avatar ?: null, $user['id']]);
            $password = (string)($_POST['password'] ?? '');
            if ($password !== '') {
                if (strlen($password) < 8) throw new RuntimeException('Kata sandi baru minimal 8 karakter.');
                q('UPDATE users SET password = ? WHERE id = ?',
                  [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            flash('success', 'Profil tersimpan.');
            redirect('admin/index.php?page=profile');
        }
    } catch (Throwable $ex) {
        flash('error', $ex->getMessage());
        redirect('admin/index.php?page=' . $page);
    }
}

// Unduh CSV pelanggan newsletter
if ($page === 'subscribers' && ($_GET['export'] ?? '') === 'csv' && $isAdmin) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="newsletter-subscribers.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'terdaftar_pada']);
    foreach (fetch_all('SELECT email, created_at FROM subscribers ORDER BY created_at') as $row) {
        fputcsv($out, [$row['email'], $row['created_at']]);
    }
    fclose($out);
    exit;
}

/* ------------------------------ Tampilan ------------------------------ */

if ($page === 'dashboard') {
    admin_header('Dasbor', 'dashboard');
    $stats = [
        ['Artikel Terbit', (int)fetch_value("SELECT COUNT(*) FROM articles WHERE status='published'")],
        ['Draf', (int)fetch_value("SELECT COUNT(*) FROM articles WHERE status='draft'")],
        ['Total Tayangan', (int)fetch_value('SELECT COALESCE(SUM(views),0) FROM articles')],
        ['Komentar Menunggu', (int)fetch_value("SELECT COUNT(*) FROM comments WHERE status='pending'")],
    ];
    // Artikel terbit 7 hari terakhir
    $chart = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-{$i} days"));
        $chart[] = [
            'label' => date('d/m', strtotime($day)),
            'total' => (int)fetch_value(
                "SELECT COUNT(*) FROM articles WHERE DATE(published_at) = ?", [$day]),
        ];
    }
    $maxChart = max(1, max(array_column($chart, 'total')));
    $recent = fetch_all(ARTICLE_SELECT . ' ORDER BY a.created_at DESC LIMIT 8');
    $popular = get_articles(['order' => 'popular', 'limit' => 5]);
    ?>
    <div class="stats">
        <?php foreach ($stats as [$label, $num]): ?>
        <div class="stat"><div class="num"><?= number_format($num, 0, ',', '.') ?></div>
        <div class="label"><?= e($label) ?></div></div>
        <?php endforeach; ?>
    </div>
    <div class="panel">
        <h2>Artikel Terbit 7 Hari Terakhir</h2>
        <div class="chart">
            <?php foreach ($chart as $bar): ?>
            <div class="bar-wrap">
                <div class="bar" style="height:<?= max(4, (int)($bar['total'] / $maxChart * 110)) ?>px"
                     title="<?= $bar['total'] ?> artikel"></div>
                <small><?= e($bar['label']) ?><br><?= $bar['total'] ?></small>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="panel">
        <div class="toolbar-row">
            <h2 style="margin:0">Artikel Terakhir</h2>
            <a class="btn" href="index.php?page=article-edit">✍️ Tulis Artikel</a>
        </div>
        <div class="table-wrap"><table>
            <tr><th>Judul</th><th>Kategori</th><th>Status</th><th>Tayangan</th><th>Tanggal</th></tr>
            <?php foreach ($recent as $article): ?>
            <tr>
                <td><a href="index.php?page=article-edit&id=<?= (int)$article['id'] ?>"><?= e($article['title']) ?></a></td>
                <td><?= e($article['category_name'] ?? '-') ?></td>
                <td><span class="badge badge-<?= e($article['status']) ?>"><?= $article['status'] === 'published' ? 'Terbit' : 'Draf' ?></span></td>
                <td><?= number_format((int)$article['views'], 0, ',', '.') ?></td>
                <td><?= e(format_date($article['published_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
    </div>
    <div class="panel">
        <h2>Terpopuler</h2>
        <div class="table-wrap"><table>
            <tr><th>Judul</th><th>Penulis</th><th>Tayangan</th></tr>
            <?php foreach ($popular as $article): ?>
            <tr><td><a href="../artikel/<?= e($article['slug']) ?>" target="_blank"><?= e($article['title']) ?></a></td>
            <td><?= e($article['author_name'] ?? '-') ?></td>
            <td><?= number_format((int)$article['views'], 0, ',', '.') ?></td></tr>
            <?php endforeach; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'articles') {
    admin_header('Artikel', 'articles');
    $filter = (string)($_GET['status'] ?? '');
    $search = trim((string)($_GET['q'] ?? ''));
    $where = [];
    $params = [];
    if (!$canEditAll) { $where[] = 'a.author_id = ?'; $params[] = $user['id']; }
    if (in_array($filter, ['draft', 'published'], true)) {
        $where[] = 'a.status = ?'; $params[] = $filter;
    }
    if ($search !== '') { $where[] = 'a.title LIKE ?'; $params[] = '%' . $search . '%'; }
    $articles = fetch_all(ARTICLE_SELECT
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY a.created_at DESC LIMIT 100', $params);
    ?>
    <div class="panel">
        <div class="toolbar-row">
            <form method="get" style="display:flex;gap:8px;flex-wrap:wrap">
                <input type="hidden" name="page" value="articles">
                <input type="text" name="q" placeholder="Cari judul…" value="<?= e($search) ?>" style="width:220px">
                <select name="status" style="width:auto">
                    <option value="">Semua status</option>
                    <option value="published" <?= $filter === 'published' ? 'selected' : '' ?>>Terbit</option>
                    <option value="draft" <?= $filter === 'draft' ? 'selected' : '' ?>>Draf</option>
                </select>
                <button class="btn btn-secondary" type="submit">Filter</button>
            </form>
            <a class="btn" href="index.php?page=article-edit">✍️ Tulis Artikel</a>
        </div>
        <div class="table-wrap"><table>
            <tr><th>Judul</th><th>Kategori</th><th>Penulis</th><th>Status</th><th>Tayangan</th><th>Tanggal Terbit</th><th>Aksi</th></tr>
            <?php foreach ($articles as $article): ?>
            <tr>
                <td>
                    <a href="index.php?page=article-edit&id=<?= (int)$article['id'] ?>"><strong><?= e($article['title']) ?></strong></a>
                    <?php if ($article['is_featured']): ?> ⭐<?php endif; ?>
                    <?php if ($article['is_breaking']): ?> <span class="badge badge-spam">Terkini</span><?php endif; ?>
                </td>
                <td><?= e($article['category_name'] ?? '-') ?></td>
                <td><?= e($article['author_name'] ?? '-') ?></td>
                <td><span class="badge badge-<?= e($article['status']) ?>">
                    <?= $article['status'] === 'published'
                        ? (strtotime($article['published_at']) > time() ? 'Terjadwal' : 'Terbit')
                        : 'Draf' ?></span></td>
                <td><?= number_format((int)$article['views'], 0, ',', '.') ?></td>
                <td><?= e(format_date($article['published_at'])) ?></td>
                <td style="white-space:nowrap">
                    <?php if ($article['status'] === 'published'): ?>
                    <a class="btn btn-secondary btn-small" target="_blank" href="../artikel/<?= e($article['slug']) ?>">Lihat</a>
                    <?php endif; ?>
                    <a class="btn btn-secondary btn-small" href="index.php?page=article-edit&id=<?= (int)$article['id'] ?>">Sunting</a>
                    <form class="inline-form" method="post" onsubmit="return confirm('Hapus artikel ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_article">
                        <input type="hidden" name="id" value="<?= (int)$article['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$articles): ?><tr><td colspan="7">Belum ada artikel.</td></tr><?php endif; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'article-edit') {
    $id = (int)($_GET['id'] ?? 0);
    $article = $id ? fetch_one('SELECT * FROM articles WHERE id = ?', [$id]) : null;
    if ($id && !$article) {
        flash('error', 'Artikel tidak ditemukan.');
        redirect('admin/index.php?page=articles');
    }
    if ($article && !$canEditAll && (int)$article['author_id'] !== (int)$user['id']) {
        flash('error', 'Anda hanya dapat menyunting artikel sendiri.');
        redirect('admin/index.php?page=articles');
    }
    admin_header($article ? 'Sunting Artikel' : 'Tulis Artikel', 'article-edit');
    $categories = fetch_all('SELECT * FROM categories ORDER BY sort_order, name');
    $tagNames = $article
        ? implode(', ', array_column(get_article_tags($id), 'name')) : '';
    $publishedValue = $article && $article['published_at']
        ? date('Y-m-d\TH:i', strtotime($article['published_at']))
        : date('Y-m-d\TH:i');
    ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_article">
        <input type="hidden" name="id" value="<?= (int)($article['id'] ?? 0) ?>">
        <div class="panel">
            <div class="form-group">
                <label>Judul Berita *</label>
                <input type="text" name="title" id="titleInput" required maxlength="255"
                       value="<?= e($article['title'] ?? '') ?>"
                       placeholder="Tulis judul yang jelas dan menarik…">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Slug URL</label>
                    <input type="text" name="slug" id="slugInput" value="<?= e($article['slug'] ?? '') ?>"
                           placeholder="otomatis-dari-judul">
                    <div class="hint">Alamat artikel: /artikel/<span id="slugPreview"><?= e($article['slug'] ?? '…') ?></span></div>
                </div>
                <div class="form-group">
                    <label>Kategori</label>
                    <select name="category_id">
                        <option value="">— Tanpa kategori —</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>"
                            <?= (int)($article['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>>
                            <?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Ringkasan / Lead</label>
                <textarea name="excerpt" rows="3" maxlength="500"
                          placeholder="Ringkasan singkat untuk daftar berita dan hasil pencarian…"><?= e($article['excerpt'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label>Isi Berita *</label>
                <div class="editor-toolbar" id="editorToolbar">
                    <button type="button" data-cmd="bold"><strong>B</strong></button>
                    <button type="button" data-cmd="italic"><em>I</em></button>
                    <button type="button" data-cmd="underline"><u>U</u></button>
                    <button type="button" data-block="h2">Judul Besar</button>
                    <button type="button" data-block="h3">Subjudul</button>
                    <button type="button" data-block="blockquote">Kutipan</button>
                    <button type="button" data-cmd="insertUnorderedList">• Daftar</button>
                    <button type="button" data-cmd="insertOrderedList">1. Daftar</button>
                    <button type="button" id="linkBtn">🔗 Tautan</button>
                    <button type="button" id="imageBtn">🖼️ Gambar URL</button>
                    <button type="button" data-cmd="removeFormat">Bersihkan Format</button>
                </div>
                <div class="rich-editor" id="richEditor" contenteditable="true"><?= $article['content'] ?? '<p>Tulis isi berita di sini. Awali dengan lead: apa, siapa, kapan, di mana, mengapa, dan bagaimana.</p>' ?></div>
                <textarea name="content" id="contentInput" hidden></textarea>
                <div class="hint"><span id="wordCount">0</span> kata · perkiraan <span id="readTime">1</span> menit baca</div>
            </div>
        </div>
        <div class="panel">
            <h2>Gambar Utama</h2>
            <?php if (!empty($article['featured_image'])): ?>
            <p><img src="<?= e(str_starts_with($article['featured_image'], 'http') ? $article['featured_image'] : '../' . $article['featured_image']) ?>"
                    alt="" style="max-width:360px;border-radius:10px"></p>
            <?php endif; ?>
            <div class="form-row">
                <div class="form-group">
                    <label>Unggah Gambar (maks. 5 MB)</label>
                    <input type="file" name="image_upload" accept="image/*">
                </div>
                <div class="form-group">
                    <label>atau URL / Path Gambar</label>
                    <input type="text" name="featured_image" value="<?= e($article['featured_image'] ?? '') ?>"
                           placeholder="uploads/2026/01/foto.jpg atau https://…">
                </div>
            </div>
            <div class="form-group">
                <label>Keterangan Foto</label>
                <input type="text" name="image_caption" value="<?= e($article['image_caption'] ?? '') ?>"
                       placeholder="Mis. Suasana lokasi kejadian. (Foto: Nama Fotografer)">
            </div>
        </div>
        <div class="panel">
            <h2>Penerbitan &amp; SEO</h2>
            <div class="form-row-3">
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="draft" <?= ($article['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draf</option>
                        <option value="published" <?= ($article['status'] ?? '') === 'published' ? 'selected' : '' ?>>Terbitkan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Waktu Terbit</label>
                    <input type="datetime-local" name="published_at" value="<?= e($publishedValue) ?>">
                    <div class="hint">Waktu mendatang = terjadwal otomatis.</div>
                </div>
                <div class="form-group">
                    <label>Tag (pisahkan koma)</label>
                    <input type="text" name="tags" value="<?= e($tagNames) ?>" placeholder="Indonesia, Digital, Pemerintah">
                </div>
            </div>
            <label class="checkbox-line">
                <input type="checkbox" name="is_featured" value="1" <?= !empty($article['is_featured']) ? 'checked' : '' ?>>
                ⭐ Berita utama (tampil di sorotan beranda)
            </label>
            <label class="checkbox-line">
                <input type="checkbox" name="is_breaking" value="1" <?= !empty($article['is_breaking']) ? 'checked' : '' ?>>
                🔴 Berita terkini (tampil di ticker berjalan)
            </label>
            <div class="form-row">
                <div class="form-group">
                    <label>Judul SEO (opsional)</label>
                    <input type="text" name="seo_title" maxlength="255" value="<?= e($article['seo_title'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Deskripsi SEO (opsional)</label>
                    <input type="text" name="seo_description" maxlength="300" value="<?= e($article['seo_description'] ?? '') ?>">
                </div>
            </div>
            <button class="btn" type="submit">💾 Simpan Artikel</button>
            <a class="btn btn-secondary" href="index.php?page=articles">Batal</a>
        </div>
    </form>
    <script>
    (function(){
      var editor=document.getElementById('richEditor'),
          content=document.getElementById('contentInput'),
          title=document.getElementById('titleInput'),
          slug=document.getElementById('slugInput'),
          preview=document.getElementById('slugPreview');
      function sync(){
        content.value=editor.innerHTML;
        var words=editor.innerText.trim().split(/\s+/).filter(Boolean).length;
        document.getElementById('wordCount').textContent=words;
        document.getElementById('readTime').textContent=Math.max(1,Math.ceil(words/200));
      }
      editor.addEventListener('input',sync); sync();
      editor.closest('form').addEventListener('submit',sync);
      document.querySelectorAll('#editorToolbar [data-cmd]').forEach(function(btn){
        btn.addEventListener('click',function(){
          document.execCommand(btn.getAttribute('data-cmd'),false,null); editor.focus(); sync();
        });
      });
      document.querySelectorAll('#editorToolbar [data-block]').forEach(function(btn){
        btn.addEventListener('click',function(){
          document.execCommand('formatBlock',false,btn.getAttribute('data-block')); editor.focus(); sync();
        });
      });
      document.getElementById('linkBtn').addEventListener('click',function(){
        var url=prompt('Alamat tautan (https://…)'); if(url) document.execCommand('createLink',false,url);
        editor.focus(); sync();
      });
      document.getElementById('imageBtn').addEventListener('click',function(){
        var url=prompt('URL gambar (unggah dulu di menu Media, lalu salin path-nya)');
        if(url) document.execCommand('insertImage',false,url);
        editor.focus(); sync();
      });
      function slugify(t){return t.toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');}
      title.addEventListener('input',function(){
        if(!slug.dataset.touched){ slug.value=slugify(title.value); }
        preview.textContent=slug.value||'…';
      });
      slug.addEventListener('input',function(){
        slug.dataset.touched='1'; preview.textContent=slug.value||'…';
      });
    })();
    </script>
    <?php
    admin_footer();
    exit;
}

if ($page === 'categories' || $page === 'tags') {
    if (!$canEditAll) { flash('error', 'Halaman ini khusus editor dan admin.'); redirect('admin/index.php'); }
    $isCategory = $page === 'categories';
    admin_header($isCategory ? 'Kategori' : 'Tag', $page);
    $editId = (int)($_GET['edit'] ?? 0);
    $table = $isCategory ? 'categories' : 'tags';
    $editing = $editId ? fetch_one("SELECT * FROM {$table} WHERE id = ?", [$editId]) : null;
    $rows = $isCategory
        ? fetch_all('SELECT c.*, COUNT(a.id) AS total FROM categories c
                     LEFT JOIN articles a ON a.category_id = c.id
                     GROUP BY c.id ORDER BY c.sort_order, c.name')
        : fetch_all('SELECT t.*, COUNT(at.article_id) AS total FROM tags t
                     LEFT JOIN article_tag at ON at.tag_id = t.id
                     GROUP BY t.id ORDER BY t.name');
    ?>
    <div class="panel">
        <h2><?= $editing ? 'Sunting' : 'Tambah' ?> <?= $isCategory ? 'Kategori' : 'Tag' ?></h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isCategory ? 'save_category' : 'save_tag' ?>">
            <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
            <div class="form-row">
                <div class="form-group"><label>Nama *</label>
                    <input type="text" name="name" required value="<?= e($editing['name'] ?? '') ?>"></div>
                <div class="form-group"><label>Slug</label>
                    <input type="text" name="slug" value="<?= e($editing['slug'] ?? '') ?>" placeholder="otomatis"></div>
            </div>
            <?php if ($isCategory): ?>
            <div class="form-row">
                <div class="form-group"><label>Deskripsi</label>
                    <input type="text" name="description" value="<?= e($editing['description'] ?? '') ?>"></div>
                <div class="form-group"><label>Urutan Tampil</label>
                    <input type="number" name="sort_order" value="<?= (int)($editing['sort_order'] ?? 0) ?>"></div>
            </div>
            <?php endif; ?>
            <button class="btn" type="submit">Simpan</button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="index.php?page=<?= e($page) ?>">Batal</a><?php endif; ?>
        </form>
    </div>
    <div class="panel">
        <div class="table-wrap"><table>
            <tr><th>Nama</th><th>Slug</th><th>Artikel</th><th>Aksi</th></tr>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong><?= e($row['name']) ?></strong></td>
                <td><code><?= e($row['slug']) ?></code></td>
                <td><?= (int)$row['total'] ?></td>
                <td style="white-space:nowrap">
                    <a class="btn btn-secondary btn-small" href="index.php?page=<?= e($page) ?>&edit=<?= (int)$row['id'] ?>">Sunting</a>
                    <form class="inline-form" method="post" onsubmit="return confirm('Hapus item ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $isCategory ? 'delete_category' : 'delete_tag' ?>">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'pages' || $page === 'page-edit') {
    if (!$canEditAll) { flash('error', 'Halaman ini khusus editor dan admin.'); redirect('admin/index.php'); }
    if ($page === 'page-edit') {
        $id = (int)($_GET['id'] ?? 0);
        $staticPage = $id ? fetch_one('SELECT * FROM pages WHERE id = ?', [$id]) : null;
        admin_header($staticPage ? 'Sunting Halaman' : 'Tambah Halaman', 'pages');
        ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_page">
            <input type="hidden" name="id" value="<?= (int)($staticPage['id'] ?? 0) ?>">
            <div class="panel">
                <div class="form-row">
                    <div class="form-group"><label>Judul *</label>
                        <input type="text" name="title" required value="<?= e($staticPage['title'] ?? '') ?>"></div>
                    <div class="form-group"><label>Slug</label>
                        <input type="text" name="slug" value="<?= e($staticPage['slug'] ?? '') ?>" placeholder="otomatis"></div>
                </div>
                <div class="form-group"><label>Isi Halaman (HTML sederhana diperbolehkan)</label>
                    <textarea name="content" rows="14"><?= e($staticPage['content'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Status</label>
                    <select name="status">
                        <option value="published" <?= ($staticPage['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Terbit</option>
                        <option value="draft" <?= ($staticPage['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draf</option>
                    </select></div>
                <button class="btn" type="submit">Simpan Halaman</button>
                <a class="btn btn-secondary" href="index.php?page=pages">Batal</a>
            </div>
        </form>
        <?php
    } else {
        admin_header('Halaman', 'pages');
        $rows = fetch_all('SELECT * FROM pages ORDER BY title');
        ?>
        <div class="panel">
            <div class="toolbar-row">
                <span>Halaman statis seperti Tentang Kami, Redaksi, dan Pedoman Media Siber.</span>
                <a class="btn" href="index.php?page=page-edit">+ Tambah Halaman</a>
            </div>
            <div class="table-wrap"><table>
                <tr><th>Judul</th><th>Slug</th><th>Status</th><th>Aksi</th></tr>
                <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['title']) ?></strong></td>
                    <td><code><?= e($row['slug']) ?></code></td>
                    <td><span class="badge badge-<?= e($row['status']) ?>"><?= $row['status'] === 'published' ? 'Terbit' : 'Draf' ?></span></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-secondary btn-small" target="_blank" href="../halaman/<?= e($row['slug']) ?>">Lihat</a>
                        <a class="btn btn-secondary btn-small" href="index.php?page=page-edit&id=<?= (int)$row['id'] ?>">Sunting</a>
                        <form class="inline-form" method="post" onsubmit="return confirm('Hapus halaman ini?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_page">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
        </div>
        <?php
    }
    admin_footer();
    exit;
}

if ($page === 'comments') {
    if (!$canEditAll) { flash('error', 'Halaman ini khusus editor dan admin.'); redirect('admin/index.php'); }
    admin_header('Komentar', 'comments');
    $filter = (string)($_GET['status'] ?? '');
    $where = in_array($filter, ['pending', 'approved', 'spam'], true) ? 'WHERE c.status = ?' : '';
    $comments = fetch_all(
        "SELECT c.*, a.title AS article_title, a.slug AS article_slug FROM comments c
         LEFT JOIN articles a ON a.id = c.article_id {$where}
         ORDER BY c.created_at DESC LIMIT 100",
        $where ? [$filter] : []);
    ?>
    <div class="panel">
        <div class="toolbar-row">
            <form method="get" style="display:flex;gap:8px">
                <input type="hidden" name="page" value="comments">
                <select name="status" style="width:auto">
                    <option value="">Semua</option>
                    <?php foreach (['pending' => 'Menunggu', 'approved' => 'Disetujui', 'spam' => 'Spam'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $filter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-secondary" type="submit">Filter</button>
            </form>
        </div>
        <div class="table-wrap"><table>
            <tr><th>Komentator</th><th>Komentar</th><th>Artikel</th><th>Status</th><th>Aksi</th></tr>
            <?php foreach ($comments as $comment): ?>
            <tr>
                <td><strong><?= e($comment['name']) ?></strong><br><small><?= e($comment['email']) ?><br><?= e(format_date($comment['created_at'], true)) ?></small></td>
                <td><?= nl2br(e($comment['content'])) ?></td>
                <td><a target="_blank" href="../artikel/<?= e($comment['article_slug']) ?>"><?= e($comment['article_title'] ?? '-') ?></a></td>
                <td><span class="badge badge-<?= e($comment['status']) ?>"><?= e($comment['status']) ?></span></td>
                <td style="white-space:nowrap">
                    <?php foreach (['approved' => 'Setujui', 'pending' => 'Tahan', 'spam' => 'Spam'] as $value => $label): ?>
                    <?php if ($comment['status'] !== $value): ?>
                    <form class="inline-form" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="comment_status">
                        <input type="hidden" name="id" value="<?= (int)$comment['id'] ?>">
                        <input type="hidden" name="status" value="<?= e($value) ?>">
                        <button class="btn btn-secondary btn-small" type="submit"><?= e($label) ?></button>
                    </form>
                    <?php endif; ?>
                    <?php endforeach; ?>
                    <form class="inline-form" method="post" onsubmit="return confirm('Hapus komentar ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_comment">
                        <input type="hidden" name="id" value="<?= (int)$comment['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$comments): ?><tr><td colspan="5">Belum ada komentar.</td></tr><?php endif; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'media') {
    admin_header('Media', 'media');
    $rows = fetch_all('SELECT m.*, u.name AS uploader FROM media m
                       LEFT JOIN users u ON u.id = m.uploaded_by
                       ORDER BY m.created_at DESC LIMIT 100');
    ?>
    <div class="panel">
        <h2>Unggah Gambar</h2>
        <form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_media">
            <div class="form-group" style="flex:1;min-width:240px;margin:0">
                <label>File gambar (JPG, PNG, GIF, WebP, SVG — maks. 5 MB)</label>
                <input type="file" name="media_upload" accept="image/*" required>
            </div>
            <button class="btn" type="submit">Unggah</button>
        </form>
        <p style="color:#6b7280">Salin path gambar untuk dipakai sebagai gambar utama atau disisipkan di isi artikel.</p>
    </div>
    <div class="panel">
        <?php if (!$rows): ?><p>Belum ada media yang diunggah.</p><?php endif; ?>
        <div class="media-grid">
            <?php foreach ($rows as $media): ?>
            <div class="media-item">
                <img src="../<?= e($media['filepath']) ?>" alt="<?= e($media['filename']) ?>">
                <div class="media-meta">
                    <code><?= e($media['filepath']) ?></code><br>
                    <small><?= e($media['uploader'] ?? '-') ?> · <?= number_format($media['size'] / 1024, 0, ',', '.') ?> KB</small>
                    <?php if ($canEditAll): ?>
                    <form method="post" onsubmit="return confirm('Hapus media ini?')" style="margin-top:8px">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_media">
                        <input type="hidden" name="id" value="<?= (int)$media['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'users' || $page === 'user-edit') {
    if (!$isAdmin) { flash('error', 'Halaman ini khusus administrator.'); redirect('admin/index.php'); }
    if ($page === 'user-edit') {
        $id = (int)($_GET['id'] ?? 0);
        $editing = $id ? fetch_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
        admin_header($editing ? 'Sunting Pengguna' : 'Tambah Pengguna', 'users');
        ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_user">
            <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
            <div class="panel">
                <div class="form-row">
                    <div class="form-group"><label>Nama Lengkap *</label>
                        <input type="text" name="name" required value="<?= e($editing['name'] ?? '') ?>"></div>
                    <div class="form-group"><label>Username *</label>
                        <input type="text" name="username" required value="<?= e($editing['username'] ?? '') ?>"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Email *</label>
                        <input type="email" name="email" required value="<?= e($editing['email'] ?? '') ?>"></div>
                    <div class="form-group"><label>Peran</label>
                        <select name="role">
                            <?php foreach (['admin' => 'Administrator — akses penuh', 'editor' => 'Editor — kelola semua konten', 'author' => 'Penulis — artikel sendiri'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($editing['role'] ?? 'author') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                </div>
                <div class="form-group"><label>Bio</label>
                    <textarea name="bio" rows="3"><?= e($editing['bio'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Kata Sandi <?= $editing ? '(kosongkan bila tidak diubah)' : '*' ?></label>
                    <input type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="8"></div>
                <button class="btn" type="submit">Simpan Pengguna</button>
                <a class="btn btn-secondary" href="index.php?page=users">Batal</a>
            </div>
        </form>
        <?php
    } else {
        admin_header('Pengguna', 'users');
        $rows = fetch_all('SELECT u.*, COUNT(a.id) AS total FROM users u
                           LEFT JOIN articles a ON a.author_id = u.id
                           GROUP BY u.id ORDER BY u.name');
        ?>
        <div class="panel">
            <div class="toolbar-row">
                <span>Administrator, editor, dan penulis redaksi.</span>
                <a class="btn" href="index.php?page=user-edit">+ Tambah Pengguna</a>
            </div>
            <div class="table-wrap"><table>
                <tr><th>Nama</th><th>Username</th><th>Email</th><th>Peran</th><th>Artikel</th><th>Aksi</th></tr>
                <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td>
                    <td><?= e($row['username']) ?></td>
                    <td><?= e($row['email']) ?></td>
                    <td><?= e(role_label($row['role'])) ?></td>
                    <td><?= (int)$row['total'] ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-secondary btn-small" href="index.php?page=user-edit&id=<?= (int)$row['id'] ?>">Sunting</a>
                        <?php if ((int)$row['id'] !== (int)$user['id']): ?>
                        <form class="inline-form" method="post" onsubmit="return confirm('Hapus pengguna ini? Artikelnya dialihkan ke akun Anda.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table></div>
        </div>
        <?php
    }
    admin_footer();
    exit;
}

if ($page === 'subscribers') {
    if (!$isAdmin) { flash('error', 'Halaman ini khusus administrator.'); redirect('admin/index.php'); }
    admin_header('Newsletter', 'subscribers');
    $rows = fetch_all('SELECT * FROM subscribers ORDER BY created_at DESC');
    ?>
    <div class="panel">
        <div class="toolbar-row">
            <span><?= count($rows) ?> pelanggan newsletter.</span>
            <a class="btn" href="index.php?page=subscribers&export=csv">⬇️ Unduh CSV</a>
        </div>
        <div class="table-wrap"><table>
            <tr><th>Email</th><th>Terdaftar</th><th>Aksi</th></tr>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= e($row['email']) ?></td>
                <td><?= e(format_date($row['created_at'], true)) ?></td>
                <td>
                    <form class="inline-form" method="post" onsubmit="return confirm('Hapus pelanggan ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_subscriber">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="3">Belum ada pelanggan.</td></tr><?php endif; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'messages') {
    if (!$isAdmin) { flash('error', 'Halaman ini khusus administrator.'); redirect('admin/index.php'); }
    admin_header('Pesan Masuk', 'messages');
    $rows = fetch_all('SELECT * FROM messages ORDER BY created_at DESC LIMIT 100');
    ?>
    <div class="panel">
        <div class="table-wrap"><table>
            <tr><th>Pengirim</th><th>Subjek &amp; Pesan</th><th>Waktu</th><th>Aksi</th></tr>
            <?php foreach ($rows as $row): ?>
            <tr<?= $row['is_read'] ? '' : ' style="background:#fef9e7"' ?>>
                <td><strong><?= e($row['name']) ?></strong><br><small><?= e($row['email']) ?></small></td>
                <td><strong><?= e($row['subject'] ?: '(tanpa subjek)') ?></strong><br><?= nl2br(e($row['content'])) ?></td>
                <td><?= e(format_date($row['created_at'], true)) ?></td>
                <td style="white-space:nowrap">
                    <?php if (!$row['is_read']): ?>
                    <form class="inline-form" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="message_read">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="btn btn-secondary btn-small" type="submit">Tandai Dibaca</button>
                    </form>
                    <?php endif; ?>
                    <form class="inline-form" method="post" onsubmit="return confirm('Hapus pesan ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_message">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="btn btn-danger btn-small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="4">Belum ada pesan masuk.</td></tr><?php endif; ?>
        </table></div>
    </div>
    <?php
    admin_footer();
    exit;
}

if ($page === 'settings') {
    if (!$isAdmin) { flash('error', 'Halaman ini khusus administrator.'); redirect('admin/index.php'); }
    admin_header('Pengaturan', 'settings');
    $s = settings();
    ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">
        <div class="panel">
            <h2>Identitas Website</h2>
            <div class="form-row">
                <div class="form-group"><label>Nama Website</label>
                    <input type="text" name="site_name" value="<?= e($s['site_name']) ?>"></div>
                <div class="form-group"><label>Slogan / Tagline</label>
                    <input type="text" name="site_tagline" value="<?= e($s['site_tagline']) ?>"></div>
            </div>
            <div class="form-group"><label>Deskripsi Website (SEO)</label>
                <textarea name="site_description" rows="3"><?= e($s['site_description']) ?></textarea></div>
            <div class="form-row">
                <div class="form-group"><label>Warna Utama</label>
                    <input type="color" name="primary_color" value="<?= e($s['primary_color']) ?>" style="height:46px"></div>
                <div class="form-group"><label>Artikel per Halaman</label>
                    <input type="number" name="posts_per_page" min="3" max="50" value="<?= e($s['posts_per_page']) ?>"></div>
            </div>
            <div class="form-group"><label>Teks Footer</label>
                <textarea name="footer_text" rows="2"><?= e($s['footer_text']) ?></textarea></div>
        </div>
        <div class="panel">
            <h2>Kontak &amp; Media Sosial</h2>
            <div class="form-row-3">
                <div class="form-group"><label>Email Redaksi</label>
                    <input type="email" name="contact_email" value="<?= e($s['contact_email']) ?>"></div>
                <div class="form-group"><label>Telepon</label>
                    <input type="text" name="contact_phone" value="<?= e($s['contact_phone']) ?>"></div>
                <div class="form-group"><label>Alamat Redaksi</label>
                    <input type="text" name="contact_address" value="<?= e($s['contact_address']) ?>"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label>Facebook (URL)</label>
                    <input type="url" name="facebook" value="<?= e($s['facebook']) ?>"></div>
                <div class="form-group"><label>Instagram (URL)</label>
                    <input type="url" name="instagram" value="<?= e($s['instagram']) ?>"></div>
                <div class="form-group"><label>X / Twitter (URL)</label>
                    <input type="url" name="twitter" value="<?= e($s['twitter']) ?>"></div>
                <div class="form-group"><label>YouTube (URL)</label>
                    <input type="url" name="youtube" value="<?= e($s['youtube']) ?>"></div>
            </div>
        </div>
        <div class="panel">
            <h2>Komentar</h2>
            <label class="checkbox-line">
                <input type="checkbox" name="comments_enabled" value="1" <?= $s['comments_enabled'] === '1' ? 'checked' : '' ?>>
                Aktifkan komentar pembaca
            </label>
            <label class="checkbox-line">
                <input type="checkbox" name="comments_moderation" value="1" <?= $s['comments_moderation'] === '1' ? 'checked' : '' ?>>
                Moderasi dulu sebelum komentar tampil
            </label>
            <button class="btn" type="submit">Simpan Pengaturan</button>
        </div>
    </form>
    <?php
    admin_footer();
    exit;
}

if ($page === 'profile') {
    admin_header('Profil Saya', 'profile');
    ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_profile">
        <div class="panel">
            <div class="form-row">
                <div class="form-group"><label>Nama Lengkap *</label>
                    <input type="text" name="name" required value="<?= e($user['name']) ?>"></div>
                <div class="form-group"><label>Email *</label>
                    <input type="email" name="email" required value="<?= e($user['email']) ?>"></div>
            </div>
            <div class="form-group"><label>Bio Penulis</label>
                <textarea name="bio" rows="3"><?= e($user['bio'] ?? '') ?></textarea></div>
            <div class="form-row">
                <div class="form-group"><label>Foto Profil (unggah)</label>
                    <input type="file" name="avatar_upload" accept="image/*"></div>
                <div class="form-group"><label>atau Path / URL Foto</label>
                    <input type="text" name="avatar" value="<?= e($user['avatar'] ?? '') ?>"></div>
            </div>
            <div class="form-group"><label>Kata Sandi Baru (kosongkan bila tidak diubah)</label>
                <input type="password" name="password" minlength="8" autocomplete="new-password"></div>
            <button class="btn" type="submit">Simpan Profil</button>
        </div>
    </form>
    <?php
    admin_footer();
    exit;
}

flash('error', 'Halaman admin tidak ditemukan.');
redirect('admin/index.php');
