<?php
declare(strict_types=1);

/**
 * Installer WebsiteFull CMS — Portal Berita
 * Buka file ini di browser setelah menyalin folder ke htdocs (XAMPP)
 * atau www (Laragon), lalu isi formulirnya.
 */

session_start();

// URL dengan garis miring di akhir (mis. /install.php/) membuat path aset
// relatif rusak dan halaman tampak kosong — arahkan ke URL yang benar.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
if (str_ends_with($requestPath, '/install.php/')) {
    header('Location: ' . substr($requestPath, 0, -1));
    exit;
}
$assetBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php')), '/');

$root = __DIR__;
$configFile = $root . '/config.php';
$alreadyInstalled = is_file($configFile);
$errors = [];
$success = false;

function e(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function slugify_install(string $text): string
{
    $text = preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(trim($text))) ?? '';
    return trim($text, '-') ?: 'artikel';
}

function schema_statements(string $driver): array
{
    $id = $driver === 'sqlite'
        ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
        : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $engine = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id {$id}, name VARCHAR(120) NOT NULL, username VARCHAR(60) NOT NULL UNIQUE,
            email VARCHAR(160) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'author', bio TEXT, avatar VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS categories (
            id {$id}, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE,
            description TEXT, sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS tags (
            id {$id}, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS articles (
            id {$id}, author_id INT NOT NULL, category_id INT,
            title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL UNIQUE,
            excerpt TEXT, content TEXT, featured_image VARCHAR(255), image_caption VARCHAR(255),
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            is_featured TINYINT NOT NULL DEFAULT 0, is_breaking TINYINT NOT NULL DEFAULT 0,
            views INT NOT NULL DEFAULT 0, seo_title VARCHAR(255), seo_description TEXT,
            published_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS article_tag (
            article_id INT NOT NULL, tag_id INT NOT NULL,
            PRIMARY KEY (article_id, tag_id)){$engine}",
        "CREATE TABLE IF NOT EXISTS comments (
            id {$id}, article_id INT NOT NULL, name VARCHAR(100) NOT NULL,
            email VARCHAR(160) NOT NULL, website VARCHAR(255), content TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS pages (
            id {$id}, title VARCHAR(200) NOT NULL, slug VARCHAR(200) NOT NULL UNIQUE,
            content TEXT, status VARCHAR(20) NOT NULL DEFAULT 'published',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS media (
            id {$id}, filename VARCHAR(255) NOT NULL, filepath VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100), size INT NOT NULL DEFAULT 0, uploaded_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT){$engine}",
        "CREATE TABLE IF NOT EXISTS subscribers (
            id {$id}, email VARCHAR(160) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
        "CREATE TABLE IF NOT EXISTS messages (
            id {$id}, name VARCHAR(100) NOT NULL, email VARCHAR(160) NOT NULL,
            subject VARCHAR(200), content TEXT NOT NULL, is_read TINYINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP){$engine}",
    ];
}

function seed_data(PDO $pdo, array $input): int
{
    $now = date('Y-m-d H:i:s');
    // Pengguna admin
    $pdo->prepare('INSERT INTO users (name, username, email, password, role, bio) VALUES (?,?,?,?,?,?)')
        ->execute([
            $input['admin_name'], $input['admin_username'], $input['admin_email'],
            password_hash($input['admin_password'], PASSWORD_DEFAULT), 'admin',
            'Pemimpin Redaksi ' . $input['site_name'] . '.',
        ]);
    $adminId = (int)$pdo->lastInsertId();

    // Pengaturan awal
    $settings = [
        'site_name' => $input['site_name'],
        'site_tagline' => 'Berita Terkini, Akurat, dan Terpercaya',
        'site_description' => 'Portal berita dengan liputan nasional, politik, ekonomi, teknologi, olahraga, hiburan, dan gaya hidup.',
        'primary_color' => '#0891b2',
        'contact_email' => $input['admin_email'],
        'comments_enabled' => '1', 'comments_moderation' => '1', 'posts_per_page' => '9',
    ];
    $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?,?)');
    foreach ($settings as $key => $value) {
        $stmt->execute([$key, $value]);
    }

    // Kategori standar portal berita
    $categories = ['Nasional', 'Politik', 'Ekonomi', 'Teknologi', 'Olahraga', 'Hiburan', 'Gaya Hidup', 'Internasional'];
    $catIds = [];
    $stmt = $pdo->prepare('INSERT INTO categories (name, slug, description, sort_order) VALUES (?,?,?,?)');
    foreach ($categories as $i => $name) {
        $stmt->execute([$name, slugify_install($name), 'Berita dan liputan seputar ' . $name . '.', $i + 1]);
        $catIds[$name] = (int)$pdo->lastInsertId();
    }

    // Tag contoh
    $tagIds = [];
    $stmt = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?,?)');
    foreach (['Indonesia', 'Pemerintah', 'Digital', 'Ekonomi Rakyat', 'Prestasi', 'Kesehatan', 'Pendidikan', 'Lingkungan'] as $name) {
        $stmt->execute([$name, slugify_install($name)]);
        $tagIds[$name] = (int)$pdo->lastInsertId();
    }

    // Artikel contoh (silakan dihapus/diganti dari panel admin)
    $paragraph = static fn(string $text): string => '<p>' . $text . '</p>';
    $articles = [
        ['Teknologi', 'Transformasi Digital Layanan Publik Kian Cepat, Warga Makin Mudah Mengurus Dokumen', true, true,
         'Pemerintah terus memperluas layanan publik berbasis digital. Berbagai dokumen kependudukan kini dapat diurus dari rumah tanpa antre panjang.',
         ['Digital', 'Pemerintah', 'Indonesia']],
        ['Ekonomi', 'UMKM Jadi Tulang Punggung Ekonomi, Digitalisasi Pemasaran Terus Didorong', true, false,
         'Usaha mikro, kecil, dan menengah menyerap sebagian besar tenaga kerja nasional. Pemasaran digital menjadi kunci memperluas pasar.',
         ['Ekonomi Rakyat', 'Digital']],
        ['Nasional', 'Gotong Royong Warga Jadi Kekuatan Menghadapi Musim Hujan', false, true,
         'Di berbagai daerah, warga bergotong royong membersihkan saluran air dan menyiapkan posko siaga menghadapi cuaca ekstrem.',
         ['Indonesia', 'Lingkungan']],
        ['Olahraga', 'Atlet Muda Indonesia Terus Berprestasi di Kancah Internasional', true, false,
         'Generasi muda atlet Indonesia menunjukkan konsistensi prestasi. Pembinaan usia dini dinilai menjadi fondasi penting.',
         ['Prestasi', 'Indonesia']],
        ['Gaya Hidup', 'Pola Hidup Sehat: Langkah Sederhana yang Berdampak Besar', false, false,
         'Tidur cukup, bergerak aktif, dan makan seimbang adalah fondasi kesehatan. Berikut panduan praktis memulainya.',
         ['Kesehatan']],
        ['Teknologi', 'Kecerdasan Buatan Mengubah Cara Kerja, Keterampilan Baru Jadi Kebutuhan', false, false,
         'Teknologi kecerdasan buatan merambah berbagai profesi. Kemampuan beradaptasi dan belajar hal baru menjadi kunci.',
         ['Digital', 'Pendidikan']],
        ['Ekonomi', 'Pasar Tradisional Berbenah, Pedagang Sambut Pembeli dengan Wajah Baru', false, false,
         'Revitalisasi pasar tradisional membuat suasana belanja lebih nyaman. Pedagang berharap kunjungan pembeli meningkat.',
         ['Ekonomi Rakyat']],
        ['Nasional', 'Literasi Digital di Sekolah, Siswa Diajak Cerdas Bermedia Sosial', false, false,
         'Sekolah-sekolah mulai memasukkan literasi digital dalam pembelajaran agar siswa mampu memilah informasi yang benar.',
         ['Pendidikan', 'Digital']],
    ];
    $stmtArticle = $pdo->prepare(
        'INSERT INTO articles (author_id, category_id, title, slug, excerpt, content, featured_image,
         image_caption, status, is_featured, is_breaking, views, published_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmtTag = $pdo->prepare('INSERT INTO article_tag (article_id, tag_id) VALUES (?,?)');
    foreach ($articles as $i => [$category, $title, $featured, $breaking, $excerpt, $tags]) {
        $content = $paragraph('<strong>JAKARTA</strong> — ' . $excerpt)
            . $paragraph('Perkembangan ini dirasakan langsung oleh masyarakat. Sejumlah warga mengaku perubahan tersebut membuat aktivitas sehari-hari menjadi lebih mudah, cepat, dan transparan dibandingkan sebelumnya.')
            . '<h2>Dampak bagi Masyarakat</h2>'
            . $paragraph('Para pengamat menilai langkah ini sebagai kemajuan penting. Namun demikian, pemerataan akses dan pendampingan tetap diperlukan agar seluruh lapisan masyarakat dapat merasakan manfaatnya secara adil.')
            . '<blockquote>“Kuncinya adalah konsistensi dan kolaborasi semua pihak, dari pemerintah, komunitas, hingga masyarakat itu sendiri.”</blockquote>'
            . $paragraph('Ke depan, berbagai pihak berharap program serupa dapat diperluas ke daerah lain dengan menyesuaikan kebutuhan dan karakteristik lokal masing-masing wilayah.')
            . $paragraph('<em>Artikel contoh dari WebsiteFull CMS. Silakan sunting atau hapus artikel ini melalui panel admin.</em>');
        $publishedAt = date('Y-m-d H:i:s', strtotime('-' . ($i * 5 + 1) . ' hours'));
        $stmtArticle->execute([
            $adminId, $catIds[$category], $title, slugify_install($title), $excerpt, $content,
            'assets/img/news-' . (($i % 6) + 1) . '.svg', 'Ilustrasi: ' . $title,
            'published', $featured ? 1 : 0, $breaking ? 1 : 0, random_int(120, 4800), $publishedAt,
        ]);
        $articleId = (int)$pdo->lastInsertId();
        foreach ($tags as $tag) {
            $stmtTag->execute([$articleId, $tagIds[$tag]]);
        }
    }

    // Halaman statis standar media berita
    $pages = [
        ['Tentang Kami', 'tentang-kami',
         '<p><strong>' . e($input['site_name']) . '</strong> adalah portal berita yang menyajikan informasi terkini, akurat, dan berimbang untuk pembaca Indonesia.</p><p>Kami berkomitmen pada jurnalisme yang bertanggung jawab: verifikasi sebelum publikasi, keberimbangan narasumber, dan hak jawab bagi semua pihak.</p>'],
        ['Redaksi', 'redaksi',
         '<p><strong>Pemimpin Redaksi:</strong> ' . e($input['admin_name']) . '</p><p><strong>Alamat Redaksi:</strong> (isi melalui menu Pengaturan di panel admin)</p><p><strong>Email:</strong> ' . e($input['admin_email']) . '</p>'],
        ['Pedoman Media Siber', 'pedoman-media-siber',
         '<p>Kami berpedoman pada Undang-Undang Pers dan Pedoman Pemberitaan Media Siber Dewan Pers, termasuk ketentuan verifikasi, ralat, hak jawab, dan pencabutan berita.</p>'],
        ['Kebijakan Privasi', 'kebijakan-privasi',
         '<p>Kami menghormati privasi pembaca. Data yang dikumpulkan melalui formulir komentar, kontak, dan newsletter hanya digunakan untuk keperluan layanan dan tidak dijual kepada pihak ketiga.</p>'],
        ['Iklan & Kerja Sama', 'iklan-kerja-sama',
         '<p>Untuk pemasangan iklan, advertorial, dan kerja sama media, silakan hubungi kami melalui halaman Kontak atau email redaksi.</p>'],
    ];
    $stmt = $pdo->prepare('INSERT INTO pages (title, slug, content, status) VALUES (?,?,?,?)');
    foreach ($pages as [$title, $slug, $content]) {
        $stmt->execute([$title, $slug, $content, 'published']);
    }
    return $adminId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled) {
    $driver = ($_POST['db_driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
    $input = [
        'site_name' => trim($_POST['site_name'] ?? 'Portal Berita'),
        'admin_name' => trim($_POST['admin_name'] ?? ''),
        'admin_username' => slugify_install($_POST['admin_username'] ?? 'admin'),
        'admin_email' => trim($_POST['admin_email'] ?? ''),
        'admin_password' => $_POST['admin_password'] ?? '',
    ];
    $dbHost = trim($_POST['db_host'] ?? '127.0.0.1');
    $dbPort = (int)($_POST['db_port'] ?? 3306);
    $dbName = trim($_POST['db_name'] ?? 'websitefull_cms');
    $dbUser = trim($_POST['db_user'] ?? 'root');
    $dbPass = $_POST['db_pass'] ?? '';

    if ($input['admin_name'] === '' || !filter_var($input['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Nama admin dan email yang valid wajib diisi.';
    }
    if (strlen($input['admin_password']) < 8) {
        $errors[] = 'Kata sandi admin minimal 8 karakter.';
    }
    if ($driver === 'mysql' && !preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        $errors[] = 'Nama database hanya boleh berisi huruf, angka, dan garis bawah.';
    }

    if (!$errors) {
        try {
            if ($driver === 'sqlite') {
                $dbFile = 'database.sqlite';
                $pdo = new PDO('sqlite:' . $root . '/' . $dbFile);
                $config = ['db_driver' => 'sqlite', 'db_name' => $dbFile];
            } else {
                $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `{$dbName}`");
                $config = [
                    'db_driver' => 'mysql', 'db_host' => $dbHost, 'db_port' => $dbPort,
                    'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
                ];
            }
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            foreach (schema_statements($driver) as $statement) {
                $pdo->exec($statement);
            }
            $existing = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($existing > 0) {
                throw new RuntimeException('Database sudah berisi data pengguna. Gunakan database kosong atau hapus tabel lama terlebih dahulu.');
            }
            seed_data($pdo, $input);
            $configPhp = "<?php\n// Konfigurasi WebsiteFull CMS — dibuat oleh installer.\n// Jangan bagikan file ini.\nreturn "
                . var_export($config, true) . ";\n";
            if (file_put_contents($configFile, $configPhp) === false) {
                throw new RuntimeException('Gagal menulis config.php. Pastikan folder aplikasi dapat ditulis oleh web server.');
            }
            $success = true;
        } catch (Throwable $ex) {
            $errors[] = 'Instalasi gagal: ' . $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi WebsiteFull CMS</title>
<link rel="stylesheet" href="<?= e($assetBase) ?>/assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
<div class="login-card" style="max-width:620px">
    <h1>📰 WebsiteFull CMS</h1>
    <p>Portal berita full custom untuk XAMPP / Laragon. Isi formulir berikut untuk memasang.</p>

    <?php if ($alreadyInstalled): ?>
        <div class="alert alert-error">
            Aplikasi sudah terpasang (file <code>config.php</code> ditemukan).
            Untuk keamanan, hapus file <code>install.php</code> dari server.
        </div>
        <a class="btn" href="./">Buka Website</a>
        <a class="btn btn-secondary" href="admin/">Panel Admin</a>
    <?php elseif ($success): ?>
        <div class="alert alert-success">
            <strong>Instalasi berhasil!</strong> Website portal berita Anda siap digunakan,
            lengkap dengan kategori, halaman redaksi, dan artikel contoh.
        </div>
        <p style="color:#6b7280">Langkah berikutnya: masuk ke panel admin, lalu
        <strong>hapus file <code>install.php</code></strong> demi keamanan.</p>
        <a class="btn" href="./">Buka Website</a>
        <a class="btn btn-secondary" href="admin/">Masuk Panel Admin</a>
    <?php else: ?>
        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endforeach; ?>
        <form method="post">
            <div class="form-group">
                <label>Nama Website</label>
                <input type="text" name="site_name" value="<?= e($_POST['site_name'] ?? 'Portal Berita') ?>" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Jenis Database</label>
                    <select name="db_driver" id="dbDriver">
                        <option value="mysql">MySQL / MariaDB (XAMPP &amp; Laragon)</option>
                        <option value="sqlite">SQLite (coba cepat, tanpa server database)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nama Database</label>
                    <input type="text" name="db_name" value="<?= e($_POST['db_name'] ?? 'websitefull_cms') ?>">
                    <div class="hint">Otomatis dibuat bila belum ada.</div>
                </div>
            </div>
            <div id="mysqlFields">
                <div class="form-row-3">
                    <div class="form-group">
                        <label>Host</label>
                        <input type="text" name="db_host" value="<?= e($_POST['db_host'] ?? '127.0.0.1') ?>">
                    </div>
                    <div class="form-group">
                        <label>Port</label>
                        <input type="number" name="db_port" value="<?= e($_POST['db_port'] ?? '3306') ?>">
                    </div>
                    <div class="form-group">
                        <label>Username Database</label>
                        <input type="text" name="db_user" value="<?= e($_POST['db_user'] ?? 'root') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Kata Sandi Database</label>
                    <input type="password" name="db_pass" placeholder="Kosongkan bila tanpa kata sandi (bawaan XAMPP/Laragon)">
                </div>
            </div>
            <hr style="border:0;border-top:1px solid #e5e2dc;margin:22px 0">
            <div class="form-row">
                <div class="form-group">
                    <label>Nama Admin / Pemimpin Redaksi</label>
                    <input type="text" name="admin_name" value="<?= e($_POST['admin_name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Username Admin</label>
                    <input type="text" name="admin_username" value="<?= e($_POST['admin_username'] ?? 'admin') ?>" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Email Admin</label>
                    <input type="email" name="admin_email" value="<?= e($_POST['admin_email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Kata Sandi Admin</label>
                    <input type="password" name="admin_password" minlength="8" required>
                    <div class="hint">Minimal 8 karakter.</div>
                </div>
            </div>
            <button class="btn" type="submit">Pasang Sekarang</button>
        </form>
        <script>
        var driver = document.getElementById('dbDriver');
        var fields = document.getElementById('mysqlFields');
        function syncFields(){ fields.style.display = driver.value === 'sqlite' ? 'none' : ''; }
        driver.addEventListener('change', syncFields); syncFields();
        </script>
    <?php endif; ?>
</div>
</div>
</body>
</html>
