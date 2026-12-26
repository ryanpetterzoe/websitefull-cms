<?php
// File diagnostik WebsiteFull CMS — hapus setelah masalah selesai.
// Ditulis kompatibel PHP 7 agar tetap jalan di versi lama.
ini_set('display_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/html; charset=utf-8');

echo '<h1>Diagnostik WebsiteFull CMS</h1>';
echo '<p>Versi PHP: <strong>' . PHP_VERSION . '</strong>'
   . (version_compare(PHP_VERSION, '8.0.0', '>=') ? ' ✅' : ' ❌ butuh PHP 8.0+') . '</p>';
echo '<p>Server: ' . htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? '-', ENT_QUOTES, 'UTF-8') . '</p>';
echo '<p>SCRIPT_NAME: ' . htmlspecialchars($_SERVER['SCRIPT_NAME'] ?? '-', ENT_QUOTES, 'UTF-8') . '</p>';
echo '<p>REQUEST_URI: ' . htmlspecialchars($_SERVER['REQUEST_URI'] ?? '-', ENT_QUOTES, 'UTF-8') . '</p>';

foreach (array('pdo_mysql', 'pdo_sqlite', 'mbstring', 'fileinfo', 'session') as $ext) {
    echo '<p>Ekstensi ' . $ext . ': ' . (extension_loaded($ext) ? '✅ ada' : '❌ TIDAK ADA') . '</p>';
}

echo '<p>config.php: ' . (is_file(__DIR__ . '/config.php') ? '✅ sudah ada (sudah terpasang)' : 'belum ada (belum terpasang)') . '</p>';
echo '<p>Folder dapat ditulis: ' . (is_writable(__DIR__) ? '✅ ya' : '❌ TIDAK') . '</p>';
echo '<p>install.php: ' . (is_file(__DIR__ . '/install.php') ? '✅ ada' : '❌ TIDAK ADA') . '</p>';
echo '<p>.htaccess: ' . (is_file(__DIR__ . '/.htaccess') ? '✅ ada' : 'tidak ada') . '</p>';

echo '<h2>Tes memuat installer</h2>';
echo '<p>Kalau baris di bawah ini muncul tanpa error, file installer sehat. '
   . 'Buka <a href="install.php">install.php</a> untuk memasang.</p>';
$source = file_get_contents(__DIR__ . '/install.php');
echo '<p>Ukuran install.php: ' . strlen($source) . ' byte'
   . (strpos($source, 'Pasang Sekarang') !== false ? ' ✅ berisi formulir' : ' ❌ tidak berisi formulir') . '</p>';
echo '<p>Selesai. Screenshot halaman ini dan kirim ke Muse bila installer tetap kosong.</p>';
