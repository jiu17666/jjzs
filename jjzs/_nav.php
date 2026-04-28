<?php
declare(strict_types=1);
$u = Auth::user();
if ($u === null) {
    return;
}
?>
<nav class="topnav">
    <a href="<?= Security::e(BASE_URL) ?>/index.php">工作台</a>
    <a href="<?= Security::e(BASE_URL) ?>/settings.php">修改密码</a>
    <?php if ($u['role'] === 'admin'): ?>
        <a href="<?= Security::e(BASE_URL) ?>/admin_users.php">用户管理</a>
    <?php endif; ?>
    <span class="who"><?= Security::e($u['username']) ?></span>
    <a href="<?= Security::e(BASE_URL) ?>/logout.php">退出</a>
</nav>
