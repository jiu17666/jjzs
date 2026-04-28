<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function boot(): void
    {
        self::pdo();
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );
            self::$pdo = new PDO(
                $dsn,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            self::$pdo->exec('SET NAMES utf8mb4');
            self::migrate();
        }
        return self::$pdo;
    }

    private static function migrate(): void
    {
        $pdo = self::$pdo;
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'member',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS texts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    content VARCHAR(2048) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_texts_content (content(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS activity_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    username VARCHAR(64) NOT NULL,
    action VARCHAR(40) NOT NULL,
    message TEXT NOT NULL,
    KEY idx_activity_logs_created (created_at),
    KEY idx_activity_logs_action_created (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS import_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    filepath VARCHAR(1000) NOT NULL,
    file_ext VARCHAR(16) NOT NULL,
    csv_col INT NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL,
    phase VARCHAR(20) NOT NULL DEFAULT 'prepare',
    total_lines INT NOT NULL DEFAULT 0,
    processed_lines INT NOT NULL DEFAULT 0,
    staged_lines INT NOT NULL DEFAULT 0,
    inserted_count INT NOT NULL DEFAULT 0,
    duplicate_count INT NOT NULL DEFAULT 0,
    error_count INT NOT NULL DEFAULT 0,
    progress DECIMAL(6,2) NOT NULL DEFAULT 0,
    batch_size INT NOT NULL DEFAULT 5000,
    last_error TEXT NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    KEY idx_import_jobs_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS import_stage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    job_id BIGINT UNSIGNED NOT NULL,
    content VARCHAR(2048) NOT NULL,
    KEY idx_import_stage_job_id (job_id),
    KEY idx_import_stage_job_content (job_id, content(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS dedup_result_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    username VARCHAR(64) NOT NULL,
    new_count INT NOT NULL DEFAULT 0,
    file_path VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_dedup_result_files_created (created_at),
    KEY idx_dedup_result_files_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    /** @return list<array{message: string}> */
    public static function dedupLogsLastDays(int $days): array
    {
        $days = max(1, min(365, $days));
        $since = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        $st = self::pdo()->prepare(
            'SELECT message FROM activity_logs WHERE action = ? AND created_at >= ? ORDER BY id DESC LIMIT 500'
        );
        $st->execute(['dedup', $since]);
        return $st->fetchAll();
    }

    public static function insertActivityLog(
        int $userId,
        string $username,
        string $action,
        string $message
    ): void {
        $st = self::pdo()->prepare(
            'INSERT INTO activity_logs (created_at, user_id, username, action, message) VALUES (?,?,?,?,?)'
        );
        $st->execute([
            date('Y-m-d H:i:s'),
            $userId,
            $username,
            $action,
            $message,
        ]);
    }

    public static function userCount(): int
    {
        return (int) self::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public static function textsCount(?string $q): int
    {
        if ($q === null || $q === '') {
            return (int) self::pdo()->query('SELECT COUNT(*) FROM texts')->fetchColumn();
        }
        $st = self::pdo()->prepare(
            'SELECT COUNT(*) FROM texts WHERE content LIKE ? ESCAPE \'!\''
        );
        $like = '%' . self::escapeLike($q) . '%';
        $st->execute([$like]);
        return (int) $st->fetchColumn();
    }

    public static function textsPage(?string $q, int $page, int $pageSize): array
    {
        $off = max(0, ($page - 1) * $pageSize);
        if ($q === null || $q === '') {
            $st = self::pdo()->prepare(
                'SELECT id, content FROM texts ORDER BY id LIMIT ? OFFSET ?'
            );
            $st->bindValue(1, $pageSize, PDO::PARAM_INT);
            $st->bindValue(2, $off, PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll();
        }
        $st = self::pdo()->prepare(
            'SELECT id, content FROM texts WHERE content LIKE ? ESCAPE \'!\''
            . ' ORDER BY id LIMIT ? OFFSET ?'
        );
        $like = '%' . self::escapeLike($q) . '%';
        $st->bindValue(1, $like);
        $st->bindValue(2, $pageSize, PDO::PARAM_INT);
        $st->bindValue(3, $off, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    private static function escapeLike(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }

    public static function allContentsFlip(): array
    {
        $rows = self::pdo()->query('SELECT content FROM texts')->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys($rows, true);
    }

    public static function insertTextsIgnore(array $lines): int
    {
        if ($lines === []) {
            return 0;
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT IGNORE INTO texts (content) VALUES (?)');
            $inserted = 0;
            foreach ($lines as $line) {
                $t = trim((string) $line);
                if ($t !== '') {
                    $st->execute([$t]);
                    $inserted += $st->rowCount();
                }
            }
            $pdo->commit();
            return $inserted;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function createImportJob(
        int $userId,
        string $filename,
        string $filepath,
        string $ext,
        int $csvCol,
        int $batchSize = 5000
    ): int {
        $st = self::pdo()->prepare(
            'INSERT INTO import_jobs (filename, filepath, file_ext, csv_col, status, batch_size, created_by, created_at)'
            . " VALUES (?,?,?,?, 'pending', ?,?,?)"
        );
        $st->execute([
            $filename,
            $filepath,
            $ext,
            max(0, $csvCol),
            max(500, min(20000, $batchSize)),
            $userId,
            date('Y-m-d H:i:s'),
        ]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function importJobByIdForUser(int $jobId, int $userId): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM import_jobs WHERE id = ? AND created_by = ?');
        $st->execute([$jobId, $userId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function claimNextPendingImportJob(): ?array
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $stPick = $pdo->query(
                "SELECT * FROM import_jobs WHERE status = 'pending' ORDER BY id LIMIT 1 FOR UPDATE"
            );
            $row = $stPick->fetch();
            if (!$row) {
                $pdo->commit();
                return null;
            }
            $st = $pdo->prepare(
                "UPDATE import_jobs SET status = 'running', started_at = ?"
                . " WHERE id = ? AND status = 'pending'"
            );
            $st->execute([date('Y-m-d H:i:s'), (int) $row['id']]);
            if ($st->rowCount() !== 1) {
                $pdo->commit();
                return null;
            }
            $pdo->commit();
            $row['status'] = 'running';
            $row['started_at'] = date('Y-m-d H:i:s');
            return $row;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updateImportJobProgress(
        int $jobId,
        string $phase,
        int $totalLines,
        int $processedLines,
        int $stagedLines
    ): void {
        $total = max(0, $totalLines);
        $processed = max(0, $processedLines);
        $progress = $total > 0 ? min(100.0, ($processed / $total) * 90.0) : 0.0;
        $st = self::pdo()->prepare(
            'UPDATE import_jobs SET phase = ?, total_lines = ?, processed_lines = ?, staged_lines = ?, progress = ? WHERE id = ?'
        );
        $st->execute([$phase, $total, $processed, $stagedLines, $progress, $jobId]);
    }

    public static function appendImportStageBatch(int $jobId, array $lines): int
    {
        if ($lines === []) {
            return 0;
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO import_stage (job_id, content) VALUES (?,?)');
            $n = 0;
            foreach ($lines as $line) {
                $t = trim((string) $line);
                if ($t === '') {
                    continue;
                }
                $st->execute([$jobId, $t]);
                $n++;
            }
            $pdo->commit();
            return $n;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function mergeImportStageIntoTexts(int $jobId): int
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT IGNORE INTO texts (content)'
                . ' SELECT DISTINCT content FROM import_stage WHERE job_id = ?'
            );
            $st->execute([$jobId]);
            $inserted = $st->rowCount();
            $pdo->commit();
            return $inserted;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function countImportStageRows(int $jobId): int
    {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM import_stage WHERE job_id = ?');
        $st->execute([$jobId]);
        return (int) $st->fetchColumn();
    }

    public static function clearImportStage(int $jobId): void
    {
        $st = self::pdo()->prepare('DELETE FROM import_stage WHERE job_id = ?');
        $st->execute([$jobId]);
    }

    public static function markImportJobFailed(int $jobId, string $error): void
    {
        $st = self::pdo()->prepare(
            "UPDATE import_jobs SET status = 'failed', phase = 'finalize', last_error = ?,"
            . " error_count = error_count + 1, finished_at = ?, progress = 100 WHERE id = ?"
        );
        $st->execute([substr($error, 0, 1000), date('Y-m-d H:i:s'), $jobId]);
    }

    public static function markImportJobSuccess(
        int $jobId,
        int $inserted,
        int $duplicates
    ): void {
        $st = self::pdo()->prepare(
            "UPDATE import_jobs SET status = 'success', phase = 'finalize', inserted_count = ?,"
            . " duplicate_count = ?, progress = 100, finished_at = ? WHERE id = ?"
        );
        $st->execute([$inserted, $duplicates, date('Y-m-d H:i:s'), $jobId]);
    }

    public static function createDedupResultFile(
        int $userId,
        string $username,
        int $newCount,
        string $filePath
    ): int {
        $st = self::pdo()->prepare(
            'INSERT INTO dedup_result_files (user_id, username, new_count, file_path, created_at) VALUES (?,?,?,?,?)'
        );
        $st->execute([$userId, $username, max(0, $newCount), $filePath, date('Y-m-d H:i:s')]);
        return (int) self::pdo()->lastInsertId();
    }

    /** @return list<array{id:int,username:string,new_count:int,file_path:string,created_at:string}> */
    public static function dedupResultFilesRecent(int $days, int $limit = 50): array
    {
        $days = max(1, min(365, $days));
        $limit = max(1, min(200, $limit));
        $since = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        $st = self::pdo()->prepare(
            'SELECT id, username, new_count, file_path, created_at'
            . ' FROM dedup_result_files WHERE created_at >= ? ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, $since);
        $st->bindValue(2, $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function dedupResultFileById(int $id): ?array
    {
        $st = self::pdo()->prepare(
            'SELECT id, user_id, username, new_count, file_path, created_at FROM dedup_result_files WHERE id = ?'
        );
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function deleteText(int $id): void
    {
        $st = self::pdo()->prepare('DELETE FROM texts WHERE id = ?');
        $st->execute([$id]);
    }

    public static function clearTexts(): void
    {
        self::pdo()->exec('TRUNCATE TABLE texts');
    }

    public static function exportSqlDump(string $dest): void
    {
        $tables = ['users', 'texts', 'activity_logs', 'import_jobs', 'import_stage', 'dedup_result_files'];
        $fp = fopen($dest, 'wb');
        if ($fp === false) {
            throw new RuntimeException('无法创建备份文件');
        }
        fwrite($fp, "-- 99助手 MySQL 逻辑备份\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($tables as $table) {
            $rows = self::pdo()->query("SELECT * FROM `{$table}`")->fetchAll();
            if ($rows === []) {
                continue;
            }
            fwrite($fp, "\n-- Table: {$table}\n");
            foreach ($rows as $row) {
                $cols = array_map(static function ($k): string {
                    return '`' . str_replace('`', '``', (string) $k) . '`';
                }, array_keys($row));
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : self::pdo()->quote((string) $v);
                }
                $sql = 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
                fwrite($fp, $sql);
            }
        }
        fwrite($fp, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fp);
    }

    public static function createUser(string $username, string $hash, string $role): void
    {
        $st = self::pdo()->prepare(
            'INSERT INTO users (username, password_hash, role) VALUES (?,?,?)'
        );
        $st->execute([$username, $hash, $role]);
    }

    public static function updatePassword(int $userId, string $hash): void
    {
        $st = self::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $st->execute([$hash, $userId]);
    }

    public static function listUsers(): array
    {
        return self::pdo()->query(
            'SELECT id, username, role, is_active, created_at FROM users ORDER BY id'
        )->fetchAll();
    }

    public static function deleteUser(int $id): void
    {
        $st = self::pdo()->prepare('DELETE FROM users WHERE id = ?');
        $st->execute([$id]);
    }

    public static function usernameExists(string $name, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            $st = self::pdo()->prepare('SELECT 1 FROM users WHERE username = ?');
            $st->execute([$name]);
        } else {
            $st = self::pdo()->prepare(
                'SELECT 1 FROM users WHERE username = ? AND id != ?'
            );
            $st->execute([$name, $exceptId]);
        }
        return (bool) $st->fetchColumn();
    }
}
