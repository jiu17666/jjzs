<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=UTF-8', true, 403);
    echo '仅支持 CLI 执行';
    exit;
}

require_once __DIR__ . '/includes/bootstrap.php';

$mode = 'daemon';
$idleSleep = 2;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--once') {
        $mode = 'once';
        continue;
    }
    if (strpos($arg, '--sleep=') === 0) {
        $v = (int) substr($arg, 8);
        if ($v >= 1 && $v <= 30) {
            $idleSleep = $v;
        }
    }
}

echo "[import-worker] mode={$mode}, idle_sleep={$idleSleep}s\n";

while (true) {
    $job = Database::claimNextPendingImportJob();
    if ($job === null) {
        if ($mode === 'once') {
            echo "[import-worker] no pending job\n";
            exit(0);
        }
        sleep($idleSleep);
        continue;
    }

    $jobId = (int) $job['id'];
    $path = (string) $job['filepath'];
    $ext = (string) $job['file_ext'];
    $csvCol = max(0, (int) $job['csv_col']);
    $batchSize = max(500, min(20000, (int) $job['batch_size']));

    echo "[import-worker] start job #{$jobId}\n";

    try {
        if (!is_file($path)) {
            throw new RuntimeException('上传源文件不存在');
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('无法读取上传文件');
        }

        $processed = 0;
        $staged = 0;
        $batch = [];
        while (true) {
            if ($ext === 'csv') {
                $row = fgetcsv($fh);
                if ($row === false) {
                    break;
                }
                $raw = isset($row[$csvCol]) ? (string) $row[$csvCol] : '';
            } else {
                $line = fgets($fh);
                if ($line === false) {
                    break;
                }
                $raw = (string) $line;
            }

            $processed++;
            $text = trim($raw);
            if ($text === '') {
                continue;
            }
            $batch[$text] = true;
            if (count($batch) >= $batchSize) {
                $chunk = array_keys($batch);
                $staged += Database::appendImportStageBatch($jobId, $chunk);
                $batch = [];
                Database::updateImportJobProgress($jobId, 'stage', $processed, $processed, $staged);
            }
        }
        fclose($fh);

        if ($batch !== []) {
            $chunk = array_keys($batch);
            $staged += Database::appendImportStageBatch($jobId, $chunk);
        }

        Database::updateImportJobProgress($jobId, 'merge', $processed, $processed, $staged);
        $inserted = Database::mergeImportStageIntoTexts($jobId);
        $duplicates = max(0, $staged - $inserted);
        Database::clearImportStage($jobId);
        @unlink($path);
        Database::markImportJobSuccess($jobId, $inserted, $duplicates);
        echo "[import-worker] done job #{$jobId}, inserted={$inserted}, duplicate={$duplicates}\n";
    } catch (Throwable $e) {
        @unlink($path);
        Database::markImportJobFailed($jobId, $e->getMessage());
        echo "[import-worker] failed job #{$jobId}: {$e->getMessage()}\n";
    }

    if ($mode === 'once') {
        exit(0);
    }
}
