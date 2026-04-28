@echo off
chcp 65001 >nul
cd /d "%~dp0"
where php >nul 2>&1
if errorlevel 1 (
    echo 未在 PATH 中找到 php.exe。请安装 PHP 7.4+ 并配置环境变量，或使用小皮/宝塔指向本文件夹。
    pause
    exit /b 1
)
echo 本目录作为网站根，浏览器打开:
echo   http://127.0.0.1:8080/install.php
echo 按 Ctrl+C 停止
php -S 127.0.0.1:8080 -t "%~dp0"
pause
