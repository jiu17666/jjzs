<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "仅支持 CLI 运行\n");
    exit(1);
}

$root = __DIR__;
$sqlitePath = $argv[1] ?? ($root . '/storage/app.db');
if (!is_file($sqlitePath)) {
    fwrite(STDERR, "SQLite 文件不存在: {$sqlitePath}\n");
    exit(1);
}
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "缺少 pdo_sqlite 扩展，无法读取 SQLite 源库\n");
    exit(1);
}
if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "缺少 pdo_mysql 扩展，无法写入 MySQL\n");
    exit(1);
}

$cfgPath = $root . '/config/database.php';
if (!is_file($cfgPath)) {
    fwrite(STDERR, "缺少 MySQL 配置文件: {$cfgPath}\n");
    exit(1);
}
/** @var mixed $cfg */
$cfg = require $cfgPath;
if (!is_array($cfg)) {
    fwrite(STDERR, "MySQL 配置格式无效\n");
    exit(1);
}
$dbHost = (string) ($cfg['host'] ?? '127.0.0.1');
$dbPort = (int) ($cfg['port'] ?? 3306);
$dbName = (string) ($cfg['name'] ?? '');
$dbUser = (string) ($cfg['user'] ?? '');
$dbPass = (string) ($cfg['pass'] ?? '');
if ($dbName === '' || $dbUser === '') {
    fwrite(STDERR, "MySQL 配置不完整（name/user 不能为空）\n");
    exit(1);
}

$sqlite = new PDO('sqlite:' . $sqlitePath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$mysql = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName),
    $dbUser,
    $dbPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

require_once $root . '/includes/bootstrap.php';

/**
 * @return bool
 */
function sqlite_table_exists(PDO $sqlite, string $table): bool
{
    $st = $sqlite->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=? LIMIT 1");
    $st->execute([$table]);
    return (bool) $st->fetchColumn();
}

/**
 * @return list<array<string,mixed>>
 */
function sqlite_all(PDO $sqlite, string $table): array
{
    return $sqlite->query('SELECT * FROM "' . $table . '"')->fetchAll();
}

function migrate_table(PDO $sqlite, PDO $mysql, string $table, array $columns): int
{
    if (!sqlite_table_exists($sqlite, $table)) {
        return 0;
    }
    $rows = sqlite_all($sqlite, $table);
    if ($rows === []) {
        return 0;
    }
    $colList = implode(',', array_map(static fn ($c) => "`{$c}`", $columns));
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $sql = "INSERT INTO `{$table}` ({$colList}) VALUES ({$placeholders})";
    $st = $mysql->prepare($sql);
    $n = 0;
    foreach ($rows as $row) {
        $params = [];
        foreach ($columns as $col) {
            $params[] = $row[$col] ?? null;
        }
        $st->execute($params);
        $n++;
    }
    return $n;
}

try {
    $mysql->beginTransaction();
    $mysql->exec('SET FOREIGN_KEY_CHECKS=0');
    $mysql->exec('TRUNCATE TABLE import_stage');
    $mysql->exec('TRUNCATE TABLE import_jobs');
    $mysql->exec('TRUNCATE TABLE dedup_result_files');
    $mysql->exec('TRUNCATE TABLE activity_logs');
    $mysql->exec('TRUNCATE TABLE texts');
    $mysql->exec('TRUNCATE TABLE users');

    $users = migrate_table($sqlite, $mysql, 'users', ['id', 'username', 'password_hash', 'role', 'is_active', 'created_at']);
    $texts = migrate_table($sqlite, $mysql, 'texts', ['id', 'content', 'created_at']);
    $logs = migrate_table($sqlite, $mysql, 'activity_logs', ['id', 'created_at', 'user_id', 'username', 'action', 'message']);
    $jobs = migrate_table($sqlite, $mysql, 'import_jobs', [
        'id',
        'filename',
        'filepath',
        'file_ext',
        'csv_col',
        'status',
        'phase',
        'total_lines',
        'processed_lines',
        'staged_lines',
        'inserted_count',
        'duplicate_count',
        'error_count',
        'progress',
        'batch_size',
        'last_error',
        'created_by',
        'created_at',
        'started_at',
        'finished_at',
    ]);
    $stage = migrate_table($sqlite, $mysql, 'import_stage', ['id', 'job_id', 'content']);
    $files = migrate_table($sqlite, $mysql, 'dedup_result_files', ['id', 'user_id', 'username', 'new_count', 'file_path', 'created_at']);

    $mysql->exec('SET FOREIGN_KEY_CHECKS=1');
    $mysql->commit();

    fwrite(STDOUT, "迁移完成\n");
    fwrite(STDOUT, "users={$users}, texts={$texts}, activity_logs={$logs}, import_jobs={$jobs}, import_stage={$stage}, dedup_result_files={$files}\n");
    exit(0);
} catch (Throwable $e) {
    if ($mysql->inTransaction()) {
        $mysql->rollBack();
    }
    fwrite(STDERR, "迁移失败: {$e->getMessage()}\n");
    exit(1);
}

