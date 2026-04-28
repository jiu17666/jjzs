<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/InstallPrecheck.php';
$precheck = InstallPrecheck::run(__DIR__);
$baseUrl = InstallPrecheck::baseUrl();

if (!$precheck['all_ok']) {
    header('Content-Type: text/html; charset=UTF-8');
    $refreshHref = ($baseUrl === '' ? '' : $baseUrl) . '/install.php';
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>99助手 · 环境检查</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl . '/assets/style.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="page">
<div class="card narrow">
    <h1>环境未就绪</h1>
    <p class="muted">请按下面「如何处理」在 <strong>宝塔</strong> 或 <strong>小皮</strong> 中操作，全部通过后点击「刷新检测」。</p>
    <?= InstallPrecheck::deployHintsHtml($baseUrl) ?>
    <?php foreach ($precheck['items'] as $it): ?>
        <div class="install-check-item<?= $it['ok'] ? ' ok' : ' bad' ?>">
            <p class="install-check-title">
                <strong><?= htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                <?php if ($it['ok']): ?>
                    <span class="ok">通过</span>
                <?php else: ?>
                    <span class="error">未通过</span>
                <?php endif; ?>
            </p>
            <p class="muted small install-check-detail"><?= htmlspecialchars($it['detail'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="small install-check-fix"><?= htmlspecialchars($it['fix'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endforeach; ?>
    <p><a class="btn primary" href="<?= htmlspecialchars($refreshHref, ENT_QUOTES, 'UTF-8') ?>">刷新检测</a></p>
</div>
</body>
</html>
    <?php
    exit;
}

require_once __DIR__ . '/includes/bootstrap.php';

function install_test_mysql(string $host, int $port, string $name, string $user, string $pass, ?string &$err): bool
{
    try {
        if ($name === '' || $user === '') {
            $err = '数据库名和账号不能为空';
            return false;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            $err = '数据库名仅支持字母、数字、下划线';
            return false;
        }
        $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
        $serverPdo = new PDO(
            $serverDsn,
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $safeDb = str_replace('`', '``', $name);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $dbDsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        $dbPdo = new PDO(
            $dbDsn,
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $dbPdo->query('SELECT 1')->fetchColumn();
        $err = null;
        return true;
    } catch (Throwable $e) {
        $err = $e->getMessage();
        return false;
    }
}

$dbError = '';
$adminError = '';
$flash = isset($_GET['db_saved']) ? '数据库配置已保存并连接成功。' : '';
$dbForm = [
    'host' => DB_HOST,
    'port' => (string) DB_PORT,
    'name' => DB_NAME,
    'user' => DB_USER,
    'pass' => DB_PASS,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf'] ?? '')) {
        $dbError = '请求无效，请重试';
    } else {
        $act = (string) ($_POST['action'] ?? '');
        if ($act === 'save_db') {
            $dbForm['host'] = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
            $dbForm['port'] = trim((string) ($_POST['db_port'] ?? '3306'));
            $dbForm['name'] = trim((string) ($_POST['db_name'] ?? ''));
            $dbForm['user'] = trim((string) ($_POST['db_user'] ?? ''));
            $dbForm['pass'] = (string) ($_POST['db_pass'] ?? '');
            $dbErr = null;
            if (install_test_mysql(
                $dbForm['host'],
                max(1, (int) $dbForm['port']),
                $dbForm['name'],
                $dbForm['user'],
                $dbForm['pass'],
                $dbErr
            )) {
                AppConfig::saveDbConfig(
                    ROOT_PATH,
                    $dbForm['host'],
                    max(1, (int) $dbForm['port']),
                    $dbForm['name'],
                    $dbForm['user'],
                    $dbForm['pass']
                );
                header('Location: ' . BASE_URL . '/install.php?db_saved=1', true, 302);
                exit;
            } else {
                $dbError = '数据库连接失败：' . (string) $dbErr;
            }
        } elseif ($act === 'create_admin') {
            $u = trim((string) ($_POST['username'] ?? ''));
            $p = (string) ($_POST['password'] ?? '');
            $p2 = (string) ($_POST['password2'] ?? '');
            if ($u === '' || strlen($u) > 64) {
                $adminError = '用户名 1–64 字符';
            } elseif ($p !== $p2) {
                $adminError = '两次密码不一致';
            } else {
                $pe = Security::validatePasswordStrength($p);
                if ($pe !== null) {
                    $adminError = $pe;
                } else {
                    try {
                        if (Database::usernameExists($u)) {
                            $adminError = '用户名已存在';
                        } else {
                            Database::createUser(
                                $u,
                                password_hash($p, PASSWORD_DEFAULT),
                                'admin'
                            );
                            header('Location: ' . BASE_URL . '/login.php?installed=1', true, 302);
                            exit;
                        }
                    } catch (Throwable $e) {
                        $adminError = '数据库不可用：' . $e->getMessage();
                    }
                }
            }
        }
    }
}

$dbConnected = false;
$dbStatus = '未配置数据库连接';
if (DB_CONFIG_READY) {
    $dbErr = null;
    $dbConnected = install_test_mysql(DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, $dbErr);
    $dbStatus = $dbConnected ? '数据库连接正常' : ('数据库连接失败：' . (string) $dbErr);
}

$userCount = 0;
if ($dbConnected) {
    try {
        $userCount = Database::userCount();
        if ($userCount > 0) {
            header('Location: ' . BASE_URL . '/login.php', true, 302);
            exit;
        }
    } catch (Throwable $e) {
        $dbConnected = false;
        $dbStatus = '数据库初始化失败：' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>99助手 · 初始化</title>
    <link rel="stylesheet" href="<?= Security::e(BASE_URL) ?>/assets/style.css">
</head>
<body class="page">
<div class="card narrow">
    <h1>首次安装</h1>
    <p class="muted">按顺序完成 2 步：先配置数据库连接，再创建管理员账号。</p>
    <?= InstallPrecheck::deployHintsHtml(BASE_URL) ?>
    <?php if ($flash !== ''): ?>
        <p class="ok"><?= Security::e($flash) ?></p>
    <?php endif; ?>
    <h2>第 1 步：数据库配置</h2>
    <p class="muted small">配置文件：<code><?= Security::e(DB_CONFIG_PATH) ?></code></p>
    <p class="<?= $dbConnected ? 'ok' : 'error' ?>"><?= Security::e($dbStatus) ?></p>
    <?php if ($dbError !== ''): ?>
        <p class="error"><?= Security::e($dbError) ?></p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <input type="hidden" name="action" value="save_db">
        <label>MySQL 主机</label>
        <input name="db_host" required value="<?= Security::e((string) $dbForm['host']) ?>">
        <label>端口</label>
        <input name="db_port" required value="<?= Security::e((string) $dbForm['port']) ?>">
        <label>数据库名</label>
        <input name="db_name" required value="<?= Security::e((string) $dbForm['name']) ?>">
        <label>数据库账号</label>
        <input name="db_user" required value="<?= Security::e((string) $dbForm['user']) ?>">
        <label>数据库密码</label>
        <input name="db_pass" type="password" value="<?= Security::e((string) $dbForm['pass']) ?>">
        <button type="submit" class="btn">保存并测试连接</button>
    </form>

    <hr>
    <h2>第 2 步：创建管理员</h2>
    <?php if (!$dbConnected): ?>
        <p class="muted">请先完成第 1 步并确保数据库连接正常。</p>
    <?php else: ?>
    <?php if ($adminError !== ''): ?>
        <p class="error"><?= Security::e($adminError) ?></p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <input type="hidden" name="action" value="create_admin">
        <label>用户名</label>
        <input name="username" required maxlength="64" autocomplete="username">
        <label>密码（≥6 位，含字母、数字、符号）</label>
        <input name="password" type="password" required autocomplete="new-password">
        <label>确认密码</label>
        <input name="password2" type="password" required autocomplete="new-password">
        <button type="submit" class="btn primary">创建并前往登录</button>
    </form>
    <?php endif; ?>
</div>
</body>
</html>
