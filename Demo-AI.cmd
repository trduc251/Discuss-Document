@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0" || exit /b 1
set "PHP_EXE=%~dp0..\php\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php"
if not defined ERP_CORE set "ERP_CORE=%~dp0..\PrivateCore\Runtime"
if not exist "%ERP_CORE%\vendor\autoload.php" (
    echo Can dat ERP_CORE tro den ERP.Core da cai thu vien Laravel.
    pause
    exit /b 1
)
echo Discuss va Documents - Ban mau cuc bo
echo Mo http://127.0.0.1:8088 de thu. Nhan Ctrl+C de dung.
"%PHP_EXE%" -d display_errors=0 -d post_max_size=256K -d file_uploads=0 -S 127.0.0.1:8088 tools/ai-demo.php
if errorlevel 1 pause
