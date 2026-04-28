<?php
declare(strict_types=1);

final class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['uid'])) {
            return null;
        }
        $st = Database::pdo()->prepare(
            'SELECT id, username, role, is_active FROM users WHERE id = ?'
        );
        $st->execute([(int) $_SESSION['uid']]);
        $u = $st->fetch();
        if (!$u || !(int) $u['is_active']) {
            self::logout();
            return null;
        }
        return $u;
    }

    public static function requireLogin(): void
    {
        if (self::user() === null) {
            header('Location: ' . BASE_URL . '/login.php', true, 302);
            exit;
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        $u = self::user();
        if ($u['role'] !== 'admin') {
            http_response_code(403);
            echo '需要管理员权限';
            exit;
        }
    }

    public static function login(string $username, string $password): bool
    {
        $st = Database::pdo()->prepare(
            'SELECT id, password_hash, is_active FROM users WHERE username = ?'
        );
        $st->execute([$username]);
        $row = $st->fetch();
        if (!$row || !(int) $row['is_active']) {
            return false;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $row['id'];
        return true;
    }

    /**
     * 校验账号密码（不创建会话），供 HTTP API 使用。
     *
     * @return array{id: int, username: string}|null
     */
    public static function verifyCredentialsForApi(string $username, string $password): ?array
    {
        if ($username === '' || $password === '') {
            return null;
        }
        $st = Database::pdo()->prepare(
            'SELECT id, username, password_hash, is_active FROM users WHERE username = ?'
        );
        $st->execute([$username]);
        $row = $st->fetch();
        if (!$row || !(int) $row['is_active']) {
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
        ];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $p['path'],
                $p['domain'],
                (bool) $p['secure'],
                (bool) $p['httponly']
            );
        }
        session_destroy();
    }

    public static function activeAdminCount(): int
    {
        return (int) Database::pdo()->query(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1"
        )->fetchColumn();
    }
}
