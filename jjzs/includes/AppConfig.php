<?php
declare(strict_types=1);

final class AppConfig
{
    /**
     * @return array{host:string,port:int,name:string,user:string,pass:string,configured:bool,path:string}
     */
    public static function loadDbConfig(string $rootPath): array
    {
        $path = $rootPath . '/config/database.php';
        if (!is_file($path)) {
            return [
                'host' => '127.0.0.1',
                'port' => 3306,
                'name' => '',
                'user' => '',
                'pass' => '',
                'configured' => false,
                'path' => $path,
            ];
        }

        /** @var mixed $data */
        $data = require $path;
        if (!is_array($data)) {
            $data = [];
        }
        return [
            'host' => (string) ($data['host'] ?? '127.0.0.1'),
            'port' => max(1, (int) ($data['port'] ?? 3306)),
            'name' => trim((string) ($data['name'] ?? '')),
            'user' => trim((string) ($data['user'] ?? '')),
            'pass' => (string) ($data['pass'] ?? ''),
            'configured' => true,
            'path' => $path,
        ];
    }

    public static function saveDbConfig(
        string $rootPath,
        string $host,
        int $port,
        string $name,
        string $user,
        string $pass
    ): void {
        $dir = $rootPath . '/config';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建 config 目录');
        }

        $path = $dir . '/database.php';
        $content = "<?php\n"
            . "declare(strict_types=1);\n\n"
            . "return [\n"
            . "    'host' => " . self::exportString($host) . ",\n"
            . "    'port' => " . max(1, $port) . ",\n"
            . "    'name' => " . self::exportString($name) . ",\n"
            . "    'user' => " . self::exportString($user) . ",\n"
            . "    'pass' => " . self::exportString($pass) . ",\n"
            . "];\n";

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException('写入数据库配置失败');
        }
    }

    private static function exportString(string $v): string
    {
        return "'" . str_replace(['\\', '\''], ['\\\\', '\\\''], $v) . "'";
    }
}

