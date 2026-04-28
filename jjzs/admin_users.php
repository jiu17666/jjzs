<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireAdmin();
$me = Auth::user();

$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf'] ?? '')) {
        $error = '请求无效';
    } elseif (($_POST['action'] ?? '') === 'add') {
        $u = trim((string) ($_POST['username'] ?? ''));
        $p = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
        if ($u === '' || strlen($u) > 64) {
            $error = '用户名 1–64 字符';
        } else {
            $pe = Security::validatePasswordStrength($p);
            if ($pe !== null) {
                $error = $pe;
            } elseif (Database::usernameExists($u)) {
                $error = '用户名已存在';
            } else {
                Database::createUser($u, password_hash($p, PASSWORD_DEFAULT), $role);
                $ok = '已添加用户';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = (int) ($_POST['user_id'] ?? 0);
        if ($id === (int) $me['id']) {
            $error = '不能删除当前登录账号';
        } elseif ($id <= 0) {
            $error = '无效用户';
        } else {
            $st = Database::pdo()->prepare('SELECT role FROM users WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) {
                $error = '用户不存在';
            } elseif ($row['role'] === 'admin' && Auth::activeAdminCount() <= 1) {
                $error = '不能删除最后一个管理员';
            } else {
                Database::deleteUser($id);
                $ok = '已删除';
            }
        }
    }
}

$users = Database::listUsers();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>用户管理 · 99助手</title>
    <link rel="stylesheet" href="<?= Security::e(BASE_URL) ?>/assets/style.css">
</head>
<body class="page">
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card">
    <h1>用户管理</h1>
    <?php if ($ok !== ''): ?><p class="ok"><?= Security::e($ok) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error"><?= Security::e($error) ?></p><?php endif; ?>

    <h2>添加用户</h2>
    <form method="post" class="inline-form">
        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <input type="hidden" name="action" value="add">
        <input name="username" placeholder="用户名" required maxlength="64">
        <input name="password" type="password" placeholder="初始密码" required>
        <select name="role">
            <option value="member">成员</option>
            <option value="admin">管理员</option>
        </select>
        <button type="submit" class="btn primary">添加</button>
    </form>

    <h2>已有用户</h2>
    <table class="tbl">
        <thead><tr><th>ID</th><th>用户名</th><th>角色</th><th>状态</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $r): ?>
            <tr>
                <td><?= (int) $r['id'] ?></td>
                <td><?= Security::e($r['username']) ?></td>
                <td><?= Security::e($r['role']) ?></td>
                <td><?= (int) $r['is_active'] ? '正常' : '禁用' ?></td>
                <td>
                    <?php if ((int) $r['id'] !== (int) $me['id']): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm('确定删除？');">
                        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" value="<?= (int) $r['id'] ?>">
                        <button type="submit" class="btn danger sm">删除</button>
                    </form>
                    <?php else: ?>
                    <span class="muted">当前</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><a class="btn" href="<?= Security::e(BASE_URL) ?>/index.php">返回工作台</a></p>
</div>
</body>
</html>
