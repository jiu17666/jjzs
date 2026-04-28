<?php
declare(strict_types=1);

final class Security
{
    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        return is_string($token)
            && isset($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }

    public static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** 至少 6 位：字母 + 数字 + 符号 */
    public static function validatePasswordStrength(string $p): ?string
    {
        if (strlen($p) < 6) {
            return '密码至少 6 位';
        }
        if (!preg_match('/[a-zA-Z]/', $p)) {
            return '密码必须包含字母';
        }
        if (!preg_match('/[0-9]/', $p)) {
            return '密码必须包含数字';
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $p)) {
            return '密码必须包含符号（如 !@#$% 等）';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $p)) {
            return '密码不能包含控制字符';
        }
        return null;
    }

    public const UPLOAD_EXT = ['txt', 'csv', 'jsonl', 'ndjson'];

    public static function safeUploadExt(string $originalName): ?string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        return in_array($ext, self::UPLOAD_EXT, true) ? $ext : null;
    }
}
