<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

Auth::requireLogin();
$me = Auth::user();
if ($me === null) {
    api_import_fail(401, 'unauthorized', '请先登录');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    api_import_create_job((int) $me['id']);
    exit;
}
if ($method === 'GET') {
    api_import_get_status((int) $me['id']);
    exit;
}
api_import_fail(405, 'method_not_allowed', '仅支持 GET / POST');

function api_import_create_job(int $userId): void
{
    if (!Security::verifyCsrf((string) ($_POST['csrf'] ?? ''))) {
        api_import_fail(403, 'bad_csrf', 'CSRF 校验失败');
    }
    if (empty($_FILES['file']) || !is_uploaded_file((string) $_FILES['file']['tmp_name'])) {
        api_import_fail(400, 'no_file', '未选择文件');
    }
    $f = $_FILES['file'];
    $ext = Security::safeUploadExt((string) ($f['name'] ?? ''));
    if ($ext === null) {
        api_import_fail(400, 'bad_file_ext', '仅允许 txt / csv / jsonl / ndjson');
    }

    $tmp = UPLOAD_PATH . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file((string) $f['tmp_name'], $tmp)) {
        api_import_fail(500, 'move_failed', '保存上传文件失败');
    }

    $csvCol = max(0, (int) ($_POST['csv_col'] ?? 0));
    $batchSize = max(500, min(20000, (int) ($_POST['batch_size'] ?? 5000)));
    $jobId = Database::createImportJob(
        $userId,
        (string) ($f['name'] ?? 'upload.' . $ext),
        $tmp,
        $ext,
        $csvCol,
        $batchSize
    );

    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(
        ['ok' => true, 'job_id' => $jobId, 'status' => 'pending'],
        JSON_UNESCAPED_UNICODE
    );
}

function api_import_get_status(int $userId): void
{
    $jobId = (int) ($_GET['id'] ?? 0);
    if ($jobId <= 0) {
        api_import_fail(400, 'bad_id', '缺少 id');
    }
    $job = Database::importJobByIdForUser($jobId, $userId);
    if ($job === null) {
        api_import_fail(404, 'job_not_found', '任务不存在');
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(
        [
            'ok' => true,
            'job' => [
                'id' => (int) $job['id'],
                'status' => (string) $job['status'],
                'phase' => (string) $job['phase'],
                'progress' => (float) $job['progress'],
                'total_lines' => (int) $job['total_lines'],
                'processed_lines' => (int) $job['processed_lines'],
                'staged_lines' => (int) $job['staged_lines'],
                'inserted_count' => (int) $job['inserted_count'],
                'duplicate_count' => (int) $job['duplicate_count'],
                'error_count' => (int) $job['error_count'],
                'last_error' => (string) $job['last_error'],
            ],
        ],
        JSON_UNESCAPED_UNICODE
    );
}

function api_import_fail(int $http, string $code, string $message): void
{
    http_response_code($http);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(
        ['ok' => false, 'error' => $code, 'message' => $message],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

