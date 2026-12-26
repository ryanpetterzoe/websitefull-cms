<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

if (!config()) {
    header('Location: ../install.php');
    exit;
}
if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identity = trim((string)($_POST['identity'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $user = fetch_one(
        'SELECT * FROM users WHERE username = ? OR email = ?', [$identity, $identity]);
    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        header('Location: index.php');
        exit;
    }
    $error = 'Username/email atau kata sandi salah.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk — <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <h1>📰 <?= e(setting('site_name')) ?></h1>
        <p>Masuk ke panel redaksi untuk menulis dan mengelola berita.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Username atau Email</label>
                <input type="text" name="identity" required autofocus autocomplete="username">
            </div>
            <div class="form-group">
                <label>Kata Sandi</label>
                <input type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn" type="submit">Masuk</button>
        </form>
        <p style="margin-top:18px;text-align:center"><a href="../">&laquo; Kembali ke website</a></p>
    </div>
</div>
</body>
</html>
