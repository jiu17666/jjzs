<?php
declare(strict_types=1);

/**
 * API 传输层：账号/密码「前后各 2 位随机 ASCII 字母」包裹，服务端剥离后验密。
 * 前缀、后缀各为 2 个字节（a–zA–Z）；中间为明文（UTF-8 用户名/密码均可）。
 */
final class ApiSupport
{
    public static function stripTransportCredential(string $obfuscated): ?string
    {
        $len = strlen($obfuscated);
        if ($len < 5) {
            return null;
        }
        $first = $obfuscated[0] ?? '';
        $second = $obfuscated[1] ?? '';
        $last = $obfuscated[$len - 1] ?? '';
        $prev = $obfuscated[$len - 2] ?? '';
        if (!self::isAsciiLetter($first) || !self::isAsciiLetter($second)
            || !self::isAsciiLetter($prev) || !self::isAsciiLetter($last)) {
            return null;
        }
        $inner = substr($obfuscated, 2, -2);
        return $inner === false ? null : $inner;
    }

    private static function isAsciiLetter(string $ch): bool
    {
        if ($ch === '' || strlen($ch) !== 1) {
            return false;
        }
        $o = ord($ch);
        return ($o >= 65 && $o <= 90) || ($o >= 97 && $o <= 122);
    }
}
