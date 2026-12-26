<?php
declare(strict_types=1);

/**
 * WebsiteFull CMS — Portal Berita
 * Bootstrap: konfigurasi, database, session, dan helper bersama.
 */

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_FILE', ROOT_PATH . '/config.php');

/** Path dasar aplikasi, mendukung instalasi di subfolder XAMPP/Laragon. */
function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    // Di Windows, dirname('/index.php') menghasilkan '\' — normalisasi lagi
    // agar URL tidak menjadi '\/install.php' (ditafsirkan browser sebagai
    // host "install.php").
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    // Halaman di /admin memakai folder induk sebagai basis.
    if (str_ends_with($dir, '/admin')) {
        $dir = substr($dir, 0, -6);
    }
    return $dir === '.' ? '' : $dir;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function config(): ?array
{
    static $config = null;
    if ($config === null) {
        $config = is_file(CONFIG_FILE) ? require CONFIG_FILE : false;
    }
    return $config ?: null;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = config();
    if (!$cfg) {
        throw new RuntimeException('Aplikasi belum terpasang. Jalankan install.php terlebih dahulu.');
    }
    if (($cfg['db_driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . ROOT_PATH . '/' . ($cfg['db_name'] ?? 'database.sqlite'));
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $cfg['db_host'] ?? '127.0.0.1',
            (int)($cfg['db_port'] ?? 3306),
            $cfg['db_name'] ?? ''
        );
        $pdo = new PDO($dsn, $cfg['db_user'] ?? 'root', $cfg['db_pass'] ?? '');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if (($cfg['db_driver'] ?? 'mysql') !== 'sqlite') {
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function fetch_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function fetch_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function fetch_value(string $sql, array $params = []): mixed
{
    $value = q($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

/* ------------------------------------------------------------------ */
/* Helper umum                                                         */
/* ------------------------------------------------------------------ */

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = strtr($text, ['à'=>'a','á'=>'a','â'=>'a','ä'=>'a','è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
        'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i','ò'=>'o','ó'=>'o','ô'=>'o','ö'=>'o',
        'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u','ñ'=>'n','ç'=>'c']);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'tanpa-judul';
}

function unique_slug(string $table, string $slug, ?int $ignoreId = null): string
{
    $base = $slug;
    $i = 2;
    while (true) {
        $sql = "SELECT COUNT(*) FROM {$table} WHERE slug = ?";
        $params = [$slug];
        if ($ignoreId) {
            $sql .= ' AND id <> ?';
            $params[] = $ignoreId;
        }
        if ((int)fetch_value($sql, $params) === 0) {
            return $slug;
        }
        $slug = $base . '-' . $i++;
    }
}

function excerpt(string $html, int $length = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '');
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length)) . '…';
}

function reading_time(string $html): int
{
    $words = str_word_count(strip_tags($html));
    return max(1, (int)ceil($words / 200));
}

function format_date(?string $datetime, bool $withTime = false): string
{
    if (!$datetime) {
        return '-';
    }
    $months = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli',
        'Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $result = date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $result . ', ' . date('H:i', $ts) . ' WIB' : $result;
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $diff = time() - (strtotime($datetime) ?: time());
    if ($diff < 60) return 'baru saja';
    if ($diff < 3600) return floor($diff / 60) . ' menit lalu';
    if ($diff < 86400) return floor($diff / 3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff / 86400) . ' hari lalu';
    return format_date($datetime);
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Silakan kembali dan coba lagi.');
    }
}

/** Bersihkan HTML artikel: hanya tag & atribut yang aman yang dipertahankan. */
function sanitize_html(string $html): string
{
    $allowed = '<p><br><strong><b><em><i><u><s><a><ul><ol><li><blockquote>'
        . '<h2><h3><h4><img><figure><figcaption><table><thead><tbody><tr><th><td><hr><span>';
    $html = strip_tags($html, $allowed);
    // Buang atribut event handler dan skema URL berbahaya.
    $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
    $html = preg_replace('/(href|src)\s*=\s*("|\')\s*(javascript|data|vbscript):[^"\']*\2/i', '$1="#"', $html) ?? $html;
    $html = preg_replace('/\sstyle\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $html) ?? $html;
    return $html;
}

/* ------------------------------------------------------------------ */
/* Pengaturan situs                                                    */
/* ------------------------------------------------------------------ */

function settings(): array
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        try {
            foreach (fetch_all('SELECT setting_key, setting_value FROM settings') as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable) {
            $settings = [];
        }
        $settings += [
            'site_name' => 'Portal Berita',
            'site_tagline' => 'Berita Terkini, Akurat, dan Terpercaya',
            'site_description' => 'Portal berita dengan liputan nasional, politik, ekonomi, teknologi, olahraga, dan gaya hidup.',
            'primary_color' => '#0891b2',
            'contact_email' => 'redaksi@example.com',
            'contact_phone' => '',
            'contact_address' => '',
            'facebook' => '', 'instagram' => '', 'twitter' => '', 'youtube' => '',
            'comments_enabled' => '1',
            'comments_moderation' => '1',
            'posts_per_page' => '9',
            'footer_text' => '',
        ];
    }
    return $settings;
}

function setting(string $key, string $default = ''): string
{
    return (string)(settings()[$key] ?? $default);
}

function save_setting(string $key, string $value): void
{
    $driver = config()['db_driver'] ?? 'mysql';
    if ($driver === 'sqlite') {
        q('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
           ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value',
          [$key, $value]);
    } else {
        q('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
          [$key, $value]);
    }
}

/* ------------------------------------------------------------------ */
/* Autentikasi & peran                                                 */
/* ------------------------------------------------------------------ */

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $user = false;
    if ($user === false) {
        $user = fetch_one('SELECT * FROM users WHERE id = ?', [(int)$_SESSION['user_id']]);
    }
    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('admin/login.php');
    }
    return $user;
}

function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses ke halaman ini.');
    }
    return $user;
}

function role_label(string $role): string
{
    return ['admin' => 'Administrator', 'editor' => 'Editor', 'author' => 'Penulis'][$role] ?? $role;
}

/* ------------------------------------------------------------------ */
/* Query konten                                                        */
/* ------------------------------------------------------------------ */

const ARTICLE_SELECT = "SELECT a.*, c.name AS category_name, c.slug AS category_slug,
    u.name AS author_name, u.username AS author_username, u.avatar AS author_avatar,
    (SELECT COUNT(*) FROM comments cm WHERE cm.article_id = a.id AND cm.status = 'approved') AS comment_count
    FROM articles a
    LEFT JOIN categories c ON c.id = a.category_id
    LEFT JOIN users u ON u.id = a.author_id";

function published_where(string $alias = 'a'): string
{
    // Pakai waktu PHP (Asia/Jakarta), bukan jam server database yang bisa
    // berbeda zona (mis. SQLite memakai UTC) agar artikel terjadwal tepat.
    $now = date('Y-m-d H:i:s');
    return "{$alias}.status = 'published' AND {$alias}.published_at <= '{$now}'";
}

function get_categories(bool $onlyWithArticles = false): array
{
    $sql = 'SELECT c.*, COUNT(a.id) AS article_count FROM categories c
            LEFT JOIN articles a ON a.category_id = c.id AND ' . published_where() . '
            GROUP BY c.id ORDER BY c.sort_order ASC, c.name ASC';
    $rows = fetch_all($sql);
    if ($onlyWithArticles) {
        $rows = array_values(array_filter($rows, fn($r) => (int)$r['article_count'] > 0));
    }
    return $rows;
}

function get_articles(array $options = []): array
{
    $where = [published_where()];
    $params = [];
    if (!empty($options['category_id'])) { $where[] = 'a.category_id = ?'; $params[] = (int)$options['category_id']; }
    if (!empty($options['author_id']))   { $where[] = 'a.author_id = ?';   $params[] = (int)$options['author_id']; }
    if (!empty($options['featured']))    { $where[] = 'a.is_featured = 1'; }
    if (!empty($options['breaking']))    { $where[] = 'a.is_breaking = 1'; }
    if (!empty($options['exclude_id']))  { $where[] = 'a.id <> ?';         $params[] = (int)$options['exclude_id']; }
    if (!empty($options['search'])) {
        $where[] = '(a.title LIKE ? OR a.excerpt LIKE ? OR a.content LIKE ?)';
        $like = '%' . $options['search'] . '%';
        array_push($params, $like, $like, $like);
    }
    if (!empty($options['tag_id'])) {
        $where[] = 'a.id IN (SELECT article_id FROM article_tag WHERE tag_id = ?)';
        $params[] = (int)$options['tag_id'];
    }
    $order = match ($options['order'] ?? 'latest') {
        'popular' => 'a.views DESC, a.published_at DESC',
        'oldest'  => 'a.published_at ASC',
        default   => 'a.published_at DESC',
    };
    $limit  = max(1, (int)($options['limit'] ?? 10));
    $offset = max(0, (int)($options['offset'] ?? 0));
    $sql = ARTICLE_SELECT . ' WHERE ' . implode(' AND ', $where)
         . " ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}";
    return fetch_all($sql, $params);
}

function count_articles(array $options = []): int
{
    $where = [published_where()];
    $params = [];
    if (!empty($options['category_id'])) { $where[] = 'a.category_id = ?'; $params[] = (int)$options['category_id']; }
    if (!empty($options['author_id']))   { $where[] = 'a.author_id = ?';   $params[] = (int)$options['author_id']; }
    if (!empty($options['search'])) {
        $where[] = '(a.title LIKE ? OR a.excerpt LIKE ? OR a.content LIKE ?)';
        $like = '%' . $options['search'] . '%';
        array_push($params, $like, $like, $like);
    }
    if (!empty($options['tag_id'])) {
        $where[] = 'a.id IN (SELECT article_id FROM article_tag WHERE tag_id = ?)';
        $params[] = (int)$options['tag_id'];
    }
    return (int)fetch_value(
        'SELECT COUNT(*) FROM articles a WHERE ' . implode(' AND ', $where), $params);
}

function get_article_by_slug(string $slug): ?array
{
    return fetch_one(ARTICLE_SELECT . ' WHERE a.slug = ? AND ' . published_where(), [$slug]);
}

function get_article_tags(int $articleId): array
{
    return fetch_all(
        'SELECT t.* FROM tags t JOIN article_tag at ON at.tag_id = t.id
         WHERE at.article_id = ? ORDER BY t.name', [$articleId]);
}

function get_popular_tags(int $limit = 15): array
{
    return fetch_all(
        'SELECT t.*, COUNT(at.article_id) AS total FROM tags t
         LEFT JOIN article_tag at ON at.tag_id = t.id
         GROUP BY t.id ORDER BY total DESC, t.name ASC LIMIT ' . max(1, $limit));
}

function article_url(array $article): string
{
    return url('artikel/' . $article['slug']);
}

function article_image(array $article): string
{
    if (!empty($article['featured_image'])) {
        $image = $article['featured_image'];
        return str_starts_with($image, 'http') ? $image : url($image);
    }
    $seed = ((int)$article['id'] % 6) + 1;
    return asset("img/news-{$seed}.svg");
}

function pagination_html(int $page, int $totalPages, string $baseUrl): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $separator = str_contains($baseUrl, '?') ? '&' : '?';
    $html = '<nav class="pagination" aria-label="Navigasi halaman">';
    if ($page > 1) {
        $html .= '<a href="' . e($baseUrl . $separator . 'page=' . ($page - 1)) . '">&laquo; Sebelumnya</a>';
    }
    for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++) {
        $class = $i === $page ? ' class="active"' : '';
        $html .= '<a' . $class . ' href="' . e($baseUrl . $separator . 'page=' . $i) . '">' . $i . '</a>';
    }
    if ($page < $totalPages) {
        $html .= '<a href="' . e($baseUrl . $separator . 'page=' . ($page + 1)) . '">Berikutnya &raquo;</a>';
    }
    return $html . '</nav>';
}
