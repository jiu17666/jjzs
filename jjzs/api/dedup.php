<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

/**
 * 去重 API：独立路径，与 login.php / 网页会话无关。
 * POST：混淆后的 username、password；正文来自 batch 或上传文件 file。
 * 推荐对外使用同目录下的 index.php（URL：{BASE_URL}/api/）；本文件保留兼容旧链接。
 */

if (Database::userCount() === 0) {
    api_dedup_fail(503, 'not_installed', '系统未安装，请先访问 install.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    api_dedup_fail(405, 'method_not_allowed', '仅支持 POST');
}

$wantJson = api_dedup_want_json();

$userRaw = (string) ($_POST['username'] ?? '');
$passRaw = (string) ($_POST['password'] ?? '');
$plainUser = ApiSupport::stripTransportCredential($userRaw);
$plainPass = ApiSupport::stripTransportCredential($passRaw);
if ($plainUser === null || $plainPass === null) {
    api_dedup_fail(400, 'bad_obfuscation', 'username/password 须为：2 位英文大小写字母 + 明文 + 2 位英文大小写字母，且总长度 ≥ 5');
}

$me = Auth::verifyCredentialsForApi($plainUser, $plainPass);
if ($me === null) {
    api_dedup_fail(401, 'unauthorized', '账号或密码错误');
}

$body = api_dedup_read_request_body();
if ($body === null) {
    api_dedup_fail(400, 'empty_input', '请提供非空的 batch 文本字段，或上传 file');
}

$lines = preg_split('/\r\n|\r|\n/', $body);
if (!is_array($lines)) {
    $lines = [];
}
$flip = Database::allContentsFlip();
$result = Dedup::run($lines, $flip);
$autoAppend = (string) ($_POST['auto_append'] ?? '0') === '1';
$nNew = count($result['lines']);

if ($autoAppend) {
    $tail = $nNew === 0 ? '（无可入库）。' : '已追加到库 ' . $nNew . ' 条。';
} else {
    $tail = '未追加到库（仅预览）。';
}
$logMsg = sprintf(
    '[API] %s · 去重：非空输入 %d 条，库中已有 %d 条，本批重复 %d 条，可入库 %d 条；%s',
    (string) $me['username'],
    (int) $result['input_nonempty'],
    (int) $result['existed'],
    (int) $result['batch_dup'],
    $nNew,
    $tail
);
Database::insertActivityLog((int) $me['id'], (string) $me['username'], 'dedup', $logMsg);

$inserted = 0;
if ($autoAppend && $nNew > 0) {
    $inserted = Database::insertTextsIgnore($result['lines']);
}

if ($wantJson) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(
        [
            'ok' => true,
            'lines' => $result['lines'],
            'input_nonempty' => $result['input_nonempty'],
            'existed' => $result['existed'],
            'batch_dup' => $result['batch_dup'],
            'new_count' => $nNew,
            'auto_append' => $autoAppend,
            'inserted_rows' => $inserted,
        ],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

header('Content-Type: text/plain; charset=UTF-8');
echo implode("\n", $result['lines']);
exit;

// --- helpers ---

function api_dedup_want_json(): bool
{
    $f = (string) ($_POST['format'] ?? $_GET['format'] ?? 'plain');
    return strtolower($f) === 'json';
}

/**
 * @return string|null 原始文本；无有效输入返回 null
 */
function api_dedup_read_request_body(): ?string
{
    if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file((string) $_FILES['file']['tmp_name'])) {
        $err = (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            api_dedup_fail(400, 'upload_error', '文件上传失败，错误码 ' . $err);
        }
        $raw = file_get_contents((string) $_FILES['file']['tmp_name']);
        if ($raw === false) {
            api_dedup_fail(400, 'upload_read_error', '无法读取上传文件');
        }
        if (trim($raw) === '') {
            return null;
        }
        return $raw;
    }
    $batch = (string) ($_POST['batch'] ?? '');
    if (trim($batch) === '') {
        return null;
    }
    return $batch;
}

function api_dedup_fail(int $http, string $code, string $message): void
{
    http_response_code($http);
    if (api_dedup_want_json()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(
            ['ok' => false, 'error' => $code, 'message' => $message],
            JSON_UNESCAPED_UNICODE
        );
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
    exit;
}
