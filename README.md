# WebsiteFull CMS — Portal Berita

Website portal berita **full custom** (PHP murni tanpa framework, tampilan modern **Tailwind CSS v4** dengan mode gelap & terang) yang siap dicoba di
**XAMPP** atau **Laragon**. Tulis berita seperti blog melalui panel redaksi, dengan
standar portal berita: kategori, tag, berita utama, berita terkini (ticker),
halaman redaksi, pedoman media siber, komentar termoderasi, newsletter, SEO,
RSS, dan sitemap.

## Fitur

### Tampilan Publik
- Beranda: berita utama (hero), sorotan, berita terbaru, seksi per kategori
- Ticker **TERKINI** untuk berita breaking
- Halaman artikel: lead, byline penulis, waktu terbit, estimasi waktu baca,
  tombol bagikan (WhatsApp, Facebook, X, Telegram, salin tautan),
  keterangan foto, tag/topik, berita terkait, navigasi sebelum/sesudah
- Komentar pembaca dengan moderasi & anti-spam (honeypot)
- Kategori, tag, halaman penulis, arsip, dan pencarian berita
- Terpopuler, topik hangat, newsletter, mode gelap/terang (mengikuti sistem + tombol toggle, tersimpan di browser), responsif untuk HP
- Halaman statis: Tentang Kami, Redaksi, Pedoman Media Siber,
  Kebijakan Privasi, Iklan & Kerja Sama
- Formulir kontak redaksi (pesan masuk ke panel admin)
- SEO: meta description, Open Graph, Twitter Card, JSON-LD `NewsArticle`,
  URL bersih (`/artikel/judul-berita`), `sitemap.php`, `rss.php`, `robots.txt`

### Panel Redaksi (`/admin`)
- Dasbor statistik + grafik artikel 7 hari terakhir
- Editor artikel kaya teks: judul, subjudul, kutipan, daftar, tautan, gambar,
  hitung kata & estimasi waktu baca, slug otomatis
- Status draf / terbit / **terjadwal** (waktu terbit mendatang)
- Tandai berita utama ⭐ dan berita terkini 🔴
- Gambar utama (unggah atau URL) + keterangan foto, judul & deskripsi SEO
- Kelola kategori, tag, dan halaman statis
- Moderasi komentar (setujui / tahan / spam / hapus)
- Pustaka media (unggah gambar maks. 5 MB)
- Pengguna dengan 3 peran: **Administrator**, **Editor**, **Penulis**
  (penulis hanya mengelola artikelnya sendiri)
- Pelanggan newsletter + unduh CSV, pesan masuk dari formulir kontak
- Pengaturan: nama situs, slogan, warna utama, kontak, media sosial,
  komentar & moderasi, jumlah artikel per halaman

### Keamanan
- Kata sandi ter-hash (`password_hash`), proteksi CSRF di semua formulir
- Prepared statement (PDO) untuk semua query
- Sanitasi HTML artikel, validasi unggahan gambar, folder `uploads`
  tidak dapat menjalankan skrip

## Cara Menjalankan di XAMPP

1. Nyalakan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Salin folder proyek ini ke `C:\xampp\htdocs\websitefull-cms`.
3. Buka browser: `http://localhost/websitefull-cms`
4. Anda diarahkan ke installer. Isi:
   - Nama website
   - Database: host `127.0.0.1`, port `3306`, username `root`,
     kata sandi dikosongkan (bawaan XAMPP), nama database bebas
     (otomatis dibuat)
   - Akun admin (nama, username, email, kata sandi)
5. Klik **Pasang Sekarang**. Kategori, halaman redaksi, dan artikel contoh
   otomatis dibuat.
6. Masuk ke panel redaksi di `http://localhost/websitefull-cms/admin`
7. **Hapus file `install.php`** setelah instalasi selesai.

## Cara Menjalankan di Laragon

1. Nyalakan Laragon (**Start All**).
2. Salin folder proyek ini ke `C:\laragon\www\websitefull-cms`.
3. Buka `http://websitefull-cms.test` (domain virtual otomatis Laragon)
   atau `http://localhost/websitefull-cms`.
4. Ikuti langkah installer yang sama seperti XAMPP
   (username database `root`, kata sandi kosong secara bawaan).

> Ingin coba tanpa MySQL? Pilih **SQLite** pada installer — database dibuat
> sebagai file `database.sqlite`, tanpa perlu server database.

## Struktur Folder

```
websitefull-cms/
├── index.php          # Front controller tampilan publik
├── install.php        # Installer (hapus setelah terpasang)
├── rss.php            # RSS feed
├── sitemap.php        # Sitemap XML
├── .htaccess          # URL bersih untuk Apache
├── app/
│   ├── bootstrap.php  # Konfigurasi, database, helper, query konten
│   └── layout.php     # Header, footer, kartu artikel, sidebar
├── admin/
│   ├── index.php      # Panel redaksi (semua modul)
│   ├── login.php
│   ├── logout.php
│   └── _layout.php
├── assets/            # CSS (input.css = sumber Tailwind v4, style.css = hasil compile), JavaScript, gambar
├── uploads/           # Gambar unggahan (per tahun/bulan)
└── database/
    └── schema.sql     # Skema MySQL (referensi; installer membuatnya otomatis)
```

## Kebutuhan

- PHP 8.0 atau lebih baru (ekstensi `pdo_mysql`, `mbstring`, `fileinfo`)
- MySQL 5.7+ / MariaDB 10.3+ (atau SQLite untuk coba cepat)
- Apache dengan `mod_rewrite` aktif (bawaan XAMPP & Laragon)

## Catatan

- Artikel, kategori, dan halaman contoh dibuat oleh installer agar website
  langsung terlihat hidup — silakan sunting atau hapus dari panel admin.
- File `config.php` dan `database.sqlite` dibuat lokal oleh installer dan
  tidak ikut ke Git (lihat `.gitignore`). Jangan bagikan `config.php`.
