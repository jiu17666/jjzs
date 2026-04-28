<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireLogin();
$me = Auth::user();

$error = '';
$ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf'] ?? '')) {
        $error = '请求无效';
    } else {
        $old = (string) ($_POST['old_password'] ?? '');
        $p = (string) ($_POST['password'] ?? '');
        $p2 = (string) ($_POST['password2'] ?? '');
        $st = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([(int) $me['id']]);
        $row = $st->fetch();
        if (!$row || !password_verify($old, $row['password_hash'])) {
            $error = '当前密码不正确';
        } elseif ($p !== $p2) {
            $error = '两次新密码不一致';
        } else {
            $pe = Security::validatePasswordStrength($p);
            if ($pe !== null) {
                $error = $pe;
            } else {
                Database::updatePassword(
                    (int) $me['id'],
                    password_hash($p, PASSWORD_DEFAULT)
                );
                $ok = '密码已更新';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>修改密码 · 99助手</title>
    <link rel="stylesheet" href="<?= Security::e(BASE_URL) ?>/assets/style.css">
</head>
<body class="page">
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card">
    <h1>修改密码</h1>
    <?php if ($ok !== ''): ?><p class="ok"><?= Security::e($ok) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error"><?= Security::e($error) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <label>当前密码</label>
        <input name="old_password" type="password" required autocomplete="current-password">
        <label>新密码（≥6，字母+数字+符号）</label>
        <input name="password" type="password" required autocomplete="new-password">
        <label>确认新密码</label>
        <input name="password2" type="password" required autocomplete="new-password">
        <button type="submit" class="btn primary">保存</button>
        <a class="btn" href="<?= Security::e(BASE_URL) ?>/index.php">返回</a>
    </form>
</div>
</body>
</html>
