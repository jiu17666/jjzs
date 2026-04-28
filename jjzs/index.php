<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (Database::userCount() === 0) {
    header('Location: ' . BASE_URL . '/install.php', true, 302);
    exit;
}

Auth::requireLogin();
$me = Auth::user();

$flashErr = $_GET['err'] ?? '';
$flashOk = '';
if (isset($_GET['imported'])) {
    $flashOk = '导入完成，新增 ' . (int) $_GET['imported'] . ' 条';
}
if (isset($_GET['auto_saved'])) {
    $flashOk = '已追加到库 ' . (int) $_GET['auto_saved'] . ' 条';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['csrf'] ?? '')) {
    $act = $_POST['action'] ?? '';
    if ($act === 'dedup') {
        unset($_SESSION['dedup_appended_flag']);
        $raw = (string) ($_POST['batch'] ?? '');
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $flip = Database::allContentsFlip();
        $result = Dedup::run($lines, $flip);
        $autoAppend = (string) ($_POST['auto_append'] ?? '0') === '1';
        $nNew = count($result['lines']);
        if ($nNew > 0) {
            $relFile = 'dedup-results/' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.txt';
            $absFile = STORAGE_PATH . '/' . $relFile;
            $ok = file_put_contents($absFile, implode("\n", array_map('strval', $result['lines'])), LOCK_EX);
            if ($ok !== false) {
                Database::createDedupResultFile((int) $me['id'], (string) $me['username'], $nNew, $relFile);
            }
        }
        if ($autoAppend) {
            $tail = $nNew === 0 ? '（无可入库）。' : '已追加到库 ' . $nNew . ' 条。';
        } else {
            $tail = '未追加到库（仅预览）。';
        }
        $logMsg = sprintf(
            '%s · 去重：非空输入 %d 条，库中已有 %d 条，本批重复 %d 条，可入库 %d 条；%s',
            (string) $me['username'],
            (int) $result['input_nonempty'],
            (int) $result['existed'],
            (int) $result['batch_dup'],
            $nNew,
            $tail
        );
        Database::insertActivityLog((int) $me['id'], (string) $me['username'], 'dedup', $logMsg);

        if ($autoAppend && $nNew > 0) {
            Database::insertTextsIgnore($result['lines']);
            $_SESSION['dedup'] = $result;
            $_SESSION['dedup_appended_flag'] = true;
            header('Location: ' . BASE_URL . '/index.php?auto_saved=' . $nNew, true, 302);
            exit;
        }
        $_SESSION['dedup'] = $result;
        header('Location: ' . BASE_URL . '/index.php', true, 302);
        exit;
    }
    if ($act === 'append') {
        if (!empty($_SESSION['dedup']['lines'])) {
            Database::insertTextsIgnore($_SESSION['dedup']['lines']);
        }
        unset($_SESSION['dedup'], $_SESSION['dedup_appended_flag']);
        header('Location: ' . BASE_URL . '/index.php?saved=1', true, 302);
        exit;
    }
    if ($act === 'download_dedup_txt') {
        $lines = $_SESSION['dedup']['lines'] ?? [];
        if (!is_array($lines) || $lines === []) {
            header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('无可下载的去重结果'), true, 302);
            exit;
        }
        $filename = 'dedup-result-' . date('Ymd-His') . '.txt';
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo implode("\n", array_map('strval', $lines));
        exit;
    }
    if ($act === 'download_dedup_history_txt') {
        $rid = (int) ($_POST['result_id'] ?? 0);
        $row = $rid > 0 ? Database::dedupResultFileById($rid) : null;
        if (!$row) {
            header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('历史结果不存在'), true, 302);
            exit;
        }
        $relPath = (string) $row['file_path'];
        $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
        if (!preg_match('/^dedup-results\/[A-Za-z0-9._-]+\.txt$/', $relPath)) {
            header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('历史结果路径无效'), true, 302);
            exit;
        }
        $absPath = STORAGE_PATH . '/' . $relPath;
        if (!is_file($absPath) || !is_readable($absPath)) {
            header('Location: ' . BASE_URL . '/index.php?err=' . rawurlencode('历史结果文件不存在'), true, 302);
            exit;
        }
        $filename = 'dedup-history-' . (int) $row['id'] . '-' . date('Ymd-His', strtotime((string) $row['created_at'])) . '.txt';
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) filesize($absPath));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        readfile($absPath);
        exit;
    }
    if ($act === 'delete_text') {
        $id = (int) ($_POST['text_id'] ?? 0);
        if ($id > 0) {
            Database::deleteText($id);
        }
        header('Location: ' . BASE_URL . '/index.php?' . http_build_query([
            'q' => $_GET['q'] ?? '',
            'page' => $_GET['page'] ?? 1,
        ]), true, 302);
        exit;
    }
}

if (isset($_GET['saved'])) {
    $flashOk = '已追加到库';
}

$dedup = $_SESSION['dedup'] ?? null;
$dedupAlreadyAppended = !empty($_SESSION['dedup_appended_flag']);
$dedupLogRows = Database::dedupLogsLastDays(7);
$dedupLogText = implode("\n", array_column($dedupLogRows, 'message'));
$dedupResultFiles = Database::dedupResultFilesRecent(30, 50);

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 50;
$total = Database::textsCount($q === '' ? null : $q);
$totalPages = max(1, (int) ceil($total / $pageSize));
if ($page > $totalPages) {
    $page = $totalPages;
}
$rows = Database::textsPage($q === '' ? null : $q, $page, $pageSize);
$totalTexts = Database::textsCount(null);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>99助手 · 工作台</title>
    <link rel="stylesheet" href="<?= Security::e(BASE_URL) ?>/assets/style.css">
</head>
<body class="page">
<?php require __DIR__ . '/_nav.php'; ?>

<?php if ($flashOk !== ''): ?><div class="banner ok"><?= Security::e($flashOk) ?></div><?php endif; ?>
<?php if ($flashErr !== ''): ?><div class="banner error"><?= Security::e($flashErr) ?></div><?php endif; ?>

<div class="grid">
    <section class="card">
        <h2>已入库（共用 · 共 <?= (int) $totalTexts ?> 条）</h2>
        <form method="get" class="row">
            <input type="search" name="q" value="<?= Security::e($q) ?>" placeholder="搜索内容">
            <button type="submit" class="btn">搜索</button>
            <a class="btn" href="<?= Security::e(BASE_URL) ?>/index.php">全部</a>
        </form>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th class="gutter">id</th><th>内容</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="gutter"><?= (int) $r['id'] ?></td>
                        <td class="mono"><?= Security::e($r['content']) ?></td>
                        <td>
                            <form method="post" style="display:inline" onsubmit="return confirm('删除该条？');">
                                <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                                <input type="hidden" name="action" value="delete_text">
                                <input type="hidden" name="text_id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn danger sm">删</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rows === []): ?>
                    <tr><td colspan="3" class="muted">无数据</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pager">
            <?php if ($page > 1): ?>
                <a class="btn" href="?<?= http_build_query(['q' => $q, 'page' => $page - 1]) ?>">上一页</a>
            <?php endif; ?>
            <span>第 <?= $page ?> / <?= $totalPages ?> 页</span>
            <?php if ($page < $totalPages): ?>
                <a class="btn" href="?<?= http_build_query(['q' => $q, 'page' => $page + 1]) ?>">下一页</a>
            <?php endif; ?>
        </div>

    </section>

    <section class="card">
        <h2>待去重</h2>
        <div class="dedup-two-col">
            <div class="dedup-left">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                    <input type="hidden" name="action" value="dedup">
                    <textarea name="batch" rows="14" placeholder="每行一条，相对上表 + 本批内去重"></textarea>
                    <div class="row dedup-actions">
                        <button type="submit" class="btn primary">执行去重</button>
                        <input type="hidden" name="auto_append" value="0">
                        <label class="inline chk-append"><input type="checkbox" name="auto_append" value="1" checked> 追加到库</label>
                    </div>
                </form>
            </div>
            <div class="dedup-right">
                <label class="muted small">日志（近 7 天 · 每条不含具体时间）</label>
                <textarea class="log-panel" readonly rows="14" title="只读"><?= Security::e($dedupLogText) ?></textarea>
                <form method="post" class="row" style="margin-top:0.5rem;">
                    <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                    <input type="hidden" name="action" value="download_dedup_txt">
                    <button type="submit" class="btn">下载可入库结果TXT</button>
                </form>
                <label class="muted small">历史可入库结果（近 30 天）</label>
                <div class="table-wrap history-wrap">
                    <table class="tbl">
                        <thead><tr><th>时间</th><th>用户</th><th>可入库</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($dedupResultFiles as $f): ?>
                            <tr>
                                <td class="mono"><?= Security::e((string) $f['created_at']) ?></td>
                                <td><?= Security::e((string) $f['username']) ?></td>
                                <td><?= (int) $f['new_count'] ?></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                                        <input type="hidden" name="action" value="download_dedup_history_txt">
                                        <input type="hidden" name="result_id" value="<?= (int) $f['id'] ?>">
                                        <button type="submit" class="btn sm">下载</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($dedupResultFiles === []): ?>
                            <tr><td colspan="4" class="muted">暂无历史结果</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <h2>批量导入（异步任务）</h2>
        <form id="import-form" method="post" action="<?= Security::e(BASE_URL) ?>/api/import_jobs.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
            <input type="file" name="file" accept=".txt,.csv,.jsonl,.ndjson" required>
            <label class="inline">CSV 列号（0 起）</label>
            <input type="number" name="csv_col" value="0" min="0" class="sm-num">
            <label class="inline">批次大小</label>
            <input type="number" name="batch_size" value="5000" min="500" max="20000" class="sm-num">
            <button type="submit" class="btn">上传并创建任务</button>
        </form>
        <p class="muted small">上传后会创建异步任务，需运行 <code>php worker_import.php</code> 处理队列。</p>
        <div id="import-job-panel" class="muted small"></div>
    </section>
</div>

<?php if ($dedup !== null): ?>
<section class="card dedup-result-card">
    <h2>去重结果</h2>
    <p class="muted">
        非空输入 <?= (int) $dedup['input_nonempty'] ?> ·
        库中已有 <?= (int) $dedup['existed'] ?> ·
        本批重复 <?= (int) $dedup['batch_dup'] ?> ·
        新增 <?= count($dedup['lines']) ?> 行
    </p>
    <?php if ($dedup['lines'] === []): ?>
        <p>没有可入库的新行</p>
    <?php else: ?>
        <p><strong>共 <?= count($dedup['lines']) ?> 行可入库</strong></p>
        <label class="muted small">结果列表（每行一条，便于复制；点「追加到库」仍以本次去重结果为准，与此处编辑无关）</label>
        <textarea class="result-lines" rows="14" spellcheck="false"><?= Security::e(implode("\n", $dedup['lines'])) ?></textarea>
        <?php if ($dedupAlreadyAppended): ?>
            <p class="ok">本批已在「执行去重」时勾选「追加到库」并写入数据库，无需再次追加。</p>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= Security::e(Security::csrfToken()) ?>">
            <input type="hidden" name="action" value="append">
            <button type="submit" class="btn primary">追加到库</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>


<script>
(function () {
    var form = document.getElementById('import-form');
    var panel = document.getElementById('import-job-panel');
    if (!form || !panel) {
        return;
    }

    var timer = null;
    function stopPolling() {
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    function render(job) {
        panel.innerHTML =
            '任务 #' + job.id + ' · 状态：' + job.status + ' / ' + job.phase
            + '<br>进度：' + job.progress.toFixed(1) + '%'
            + '，已处理：' + job.processed_lines + '，暂存：' + job.staged_lines
            + '，新增：' + job.inserted_count + '，重复：' + job.duplicate_count
            + (job.last_error ? ('<br><span class="error">错误：' + job.last_error + '</span>') : '');
    }

    function poll(jobId) {
        fetch('<?= Security::e(BASE_URL) ?>/api/import_jobs.php?id=' + encodeURIComponent(jobId), {
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        }).then(function (data) {
            if (!data || !data.ok || !data.job) {
                throw new Error('读取任务状态失败');
            }
            render(data.job);
            if (data.job.status === 'success' || data.job.status === 'failed' || data.job.status === 'cancelled') {
                stopPolling();
            }
        }).catch(function (err) {
            panel.innerHTML = '<span class="error">' + String(err.message || err) + '</span>';
            stopPolling();
        });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        stopPolling();
        panel.textContent = '正在创建任务...';
        var fd = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        }).then(function (data) {
            if (!data || !data.ok || !data.job_id) {
                throw new Error((data && data.message) ? data.message : '创建任务失败');
            }
            panel.textContent = '任务已创建，ID=' + data.job_id + '，等待 Worker 处理...';
            poll(data.job_id);
            timer = window.setInterval(function () {
                poll(data.job_id);
            }, 1500);
        }).catch(function (err) {
            panel.innerHTML = '<span class="error">' + String(err.message || err) + '</span>';
        });
    });
})();
</script>

</body>
</html>
