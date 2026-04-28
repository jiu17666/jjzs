<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (Database::userCount() === 0) {
    header('Location: ' . BASE_URL . '/install.php', true, 302);
    exit;
}

if (Auth::user() !== null) {
    header('Location: ' . BASE_URL . '/index.php', true, 302);
    exit;
}

$error = '';
if (isset($_GET['installed'])) {
    $error = ''; // flash ok
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf'] ?? '')) {
        $error = '请求无效';
    } else {
        $u = trim((string) ($_POST['username'] ?? ''));
        $p = (string) ($_POST['password'] ?? '');
        if (!Auth::login($u, $p)) {
            $error = '账号或密码错误';
        } else {
            header('Location: ' . BASE_URL . '/index.php', true, 302);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>99助手 · 登录</title>
    <link rel="stylesheet" href="<?= Security::e(BASE_URL) ?>/assets/style.css">
</head>
<body class="page">
<div class="card narrow">
    <h1>99助手</h1>
    <p class="muted">文本去重 · 共用库</p>
    <?php if (isset($_GET['installed'])): ?>
        <p class="ok">安装成功，请登录</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="error"><?= Security::e($error) ?></p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <label>用户名</label>
        <input name="username" required autocomplete="username">
        <label>密码</label>
        <input name="password" type="password" required autocomplete="current-password">
        <button type="submit" class="btn primary">登录</button>
    </form>
</div>
</body>
</html>
