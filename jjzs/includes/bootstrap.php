<?php
declare(strict_types=1);

if (version_compare(PHP_VERSION, '7.4.0', '<')) {
    header('Content-Type: text/plain; charset=UTF-8', true, 500);
    echo '需要 PHP 7.4 或更高版本（当前 ' . PHP_VERSION . '）。';
    exit;
}

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

define('ROOT_PATH', dirname(__DIR__));
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('UPLOAD_PATH', STORAGE_PATH . '/uploads');
define('DEDUP_RESULT_PATH', STORAGE_PATH . '/dedup-results');

require_once __DIR__ . '/AppConfig.php';
$dbConfig = AppConfig::loadDbConfig(ROOT_PATH);
define('DB_HOST', $dbConfig['host']);
define('DB_PORT', $dbConfig['port']);
define('DB_NAME', $dbConfig['name']);
define('DB_USER', $dbConfig['user']);
define('DB_PASS', $dbConfig['pass']);
define('DB_CONFIG_READY', $dbConfig['configured'] && DB_NAME !== '' && DB_USER !== '');
define('DB_CONFIG_PATH', $dbConfig['path']);

$script = $_SERVER['SCRIPT_NAME'] ?? '';
$dir = str_replace('\\', '/', dirname($script));
// 从 api/ 下脚本访问时，站点根应为上一级（与 index.php、install.php 一致）
if (basename($dir) === 'api') {
    $base = dirname($dir);
} else {
    $base = $dir;
}
if ($base === '/' || $base === '\\') {
    $base = '';
}
define('BASE_URL', rtrim($base, '/'));

if (PHP_SAPI !== 'cli' && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'install.php' && !DB_CONFIG_READY) {
    header('Location: ' . BASE_URL . '/install.php', true, 302);
    exit;
}

require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Dedup.php';
require_once __DIR__ . '/ApiSupport.php';

if (!is_dir(STORAGE_PATH)) {
    mkdir(STORAGE_PATH, 0750, true);
}
if (!is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0750, true);
}
if (!is_dir(DEDUP_RESULT_PATH)) {
    mkdir(DEDUP_RESULT_PATH, 0750, true);
}
