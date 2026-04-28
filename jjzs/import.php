<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf'] ?? '')) {
    header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('导入请求无效'), true, 302);
    exit;
}

if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
    header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('未选择文件'), true, 302);
    exit;
}

$f = $_FILES['file'];
$ext = Security::safeUploadExt($f['name'] ?? '');
if ($ext === null) {
    header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('仅允许 txt / csv / jsonl / ndjson'), true, 302);
    exit;
}

$tmp = UPLOAD_PATH . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
if (!move_uploaded_file($f['tmp_name'], $tmp)) {
    header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('保存上传失败'), true, 302);
    exit;
}

$added = 0;
try {
    if ($ext === 'csv') {
        $fh = fopen($tmp, 'rb');
        if ($fh === false) {
            throw new RuntimeException('读取失败');
        }
        $col = max(0, (int) ($_POST['csv_col'] ?? 0));
        $batch = [];
        while (($row = fgetcsv($fh)) !== false) {
            if (isset($row[$col]) && $row[$col] !== null && (string) $row[$col] !== '') {
                $batch[] = trim((string) $row[$col]);
            }
            if (count($batch) >= 800) {
                $added += Database::insertTextsIgnore($batch);
                $batch = [];
            }
        }
        fclose($fh);
        if ($batch !== []) {
            $added += Database::insertTextsIgnore($batch);
        }
    } else {
        $fh = fopen($tmp, 'rb');
        if ($fh === false) {
            throw new RuntimeException('读取失败');
        }
        $batch = [];
        while (($line = fgets($fh)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $batch[] = $line;
            if (count($batch) >= 800) {
                $added += Database::insertTextsIgnore($batch);
                $batch = [];
            }
        }
        fclose($fh);
        if ($batch !== []) {
            $added += Database::insertTextsIgnore($batch);
        }
    }
} finally {
    @unlink($tmp);
}

header('Location: ' . BASE_URL . '/index.php?imported=' . $added, true, 302);
