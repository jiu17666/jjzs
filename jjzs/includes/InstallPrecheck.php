<?php
declare(strict_types=1);

final class InstallPrecheck
{
    /**
     * @return array{all_ok: bool, items: list<array{ok: bool, title: string, detail: string, fix: string}>}
     */
    public static function run(string $projectRoot): array
    {
        $items = [];

        $phpOk = version_compare(PHP_VERSION, '7.4.0', '>=');
        $items[] = [
            'ok' => $phpOk,
            'title' => 'PHP 版本',
            'detail' => $phpOk
                ? '当前 ' . PHP_VERSION . '，满足 ≥ 7.4'
                : '当前 ' . PHP_VERSION . '，需要 7.4 及以上',
            'fix' => "宝塔：网站 → 选中站点 →「设置」→「PHP版本」→ 选 php7.4 / 8.x → 保存。若无高版本：「软件商店」→ 安装 PHP。\n"
                . '小皮：确认站点使用的 PHP 为 7.4 及以上。',
        ];

        $pdoSqliteOk = extension_loaded('pdo_mysql');
        $items[] = [
            'ok' => $pdoSqliteOk,
            'title' => 'PDO MySQL 扩展（必选）',
            'detail' => $pdoSqliteOk
                ? '已加载 pdo_mysql'
                : '未检测到 pdo_mysql',
            'fix' => "宝塔：「软件商店」→「已安装」→ 点站点正在使用的 PHP →「设置」→「安装扩展」→ 勾选 **pdo_mysql** → 安装 → 重载 PHP。\n"
                . '小皮：「软件管理」→ 当前 PHP →「扩展」→ 勾选 **pdo_mysql** → 重启 Apache/Nginx。',
        ];

        $storage = $projectRoot . DIRECTORY_SEPARATOR . 'storage';
        $uploads = $storage . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($storage)) {
            @mkdir($storage, 0750, true);
        }
        if (!is_dir($uploads)) {
            @mkdir($uploads, 0750, true);
        }

        $storageOk = is_dir($storage) && is_writable($storage);
        $items[] = [
            'ok' => $storageOk,
            'title' => 'storage 目录可写',
            'detail' => $storageOk
                ? 'storage 存在且可写'
                : '目录不可写或创建失败：' . $storage,
            'fix' => "宝塔：「文件」→ 进入网站目录 → 选中 storage →「权限」755/775；所有者选 www。\n"
                . '小皮：文件夹「属性」→「安全」→ 给 Users 勾选「修改」。',
        ];

        $uploadOk = is_dir($uploads) && is_writable($uploads);
        $items[] = [
            'ok' => $uploadOk,
            'title' => 'storage/uploads 可写',
            'detail' => $uploadOk
                ? 'uploads 存在且可写'
                : '目录不可写：' . $uploads,
            'fix' => '与上一项相同，确保 storage 与 storage/uploads 对运行 PHP 的用户均可写。',
        ];

        $allOk = true;
        foreach ($items as $it) {
            if (!$it['ok']) {
                $allOk = false;
                break;
            }
        }

        return ['all_ok' => $allOk, 'items' => $items];
    }

    public static function baseUrl(): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $base = str_replace('\\', '/', dirname($script));
        if ($base === '/' || $base === '\\') {
            $base = '';
        }
        return rtrim($base, '/');
    }

    /**
     * 安装页共用的部署说明与按当前 SCRIPT 自动拼好的路径（与 BASE_URL 规则一致）。
     *
     * @param string $publicBase InstallPrecheck::baseUrl() 或 bootstrap 的 BASE_URL
     */
    public static function deployHintsHtml(string $publicBase): string
    {
        $p = $publicBase === '' ? '' : $publicBase;
        $e = static function (string $s): string {
            return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        };
        $installPath = $p . '/install.php';
        $loginPath = $p . '/login.php';
        $apiPath = $p . '/api/';

        $abs = self::absoluteUrlPrefix();
        $quickLinks = '';
        if ($abs !== '') {
            $quickLinks = '<p class="install-quick-links"><strong>本机可直接打开</strong>（自动拼好域名）：'
                . ' <a href="' . $e($abs . $installPath) . '">安装/检测</a>'
                . ' · <a href="' . $e($abs . $loginPath) . '">登录</a>'
                . ' · <span class="muted">API 仅 POST</span> <code>' . $e($apiPath) . '</code></p>';
        }

        return '<section class="install-deploy-hints muted small" aria-label="部署与 API 说明">'
            . '<p><strong>最简部署</strong>：① 整包放到网站目录（根目录或子目录均可）② 用浏览器打开下方路径 ③ 自检全绿后创建管理员。'
            . ' 程序会尝试自动创建 <code>storage</code>；若仍有红字，再在面板里把该目录设为可写。</p>'
            . $quickLinks
            . '<p><strong>路径（相对站点根）</strong>：安装 <code>' . $e($installPath) . '</code> · 登录 <code>' . $e($loginPath)
            . '</code> · 去重 API <code>' . $e($apiPath) . '</code>（脚本传用户名/密码须「2 位英文 + 明文 + 2 位英文」，见 <code>API.md</code>）。</p>'
            . '<p><strong>Nginx</strong> 请禁止直接访问 <code>includes</code>、<code>storage</code>（示例见 README）。<strong>上线后</strong>请关掉或限制 <code>install.php</code>。</p>'
            . '</section>';
    }

    /** @return string 如 https://example.com，无法判断时返回空 */
    private static function absoluteUrlPrefix(): string
    {
        $host = isset($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : '';
        if ($host === '' || !preg_match('/^[a-zA-Z0-9._\\-:]+$/', $host)) {
            return '';
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
        $scheme = $https ? 'https' : 'http';
        return $scheme . '://' . $host;
    }
}
