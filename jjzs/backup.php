<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf'] ?? '')) {
    http_response_code(400);
    echo '无效请求';
    exit;
}

$name = '99助手备份_' . date('Ymd_His') . '.sql';
$tmp = STORAGE_PATH . '/dump_' . bin2hex(random_bytes(8)) . '.sql';

try {
    Database::exportSqlDump($tmp);
    if (!is_readable($tmp)) {
        throw new RuntimeException('备份失败');
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
    header('Content-Length: ' . (string) filesize($tmp));
    readfile($tmp);
    exit;
} finally {
    @unlink($tmp);
}
