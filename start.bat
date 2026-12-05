@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0" || exit /b 1
if not exist "xkt\api.php" goto missing_project
if not exist "xkt-data\db.php" goto missing_project

set "phpExe=D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe"
if exist "%phpExe%" goto check_php
set "phpExe="
for %%P in (php.exe) do set "phpExe=%%~$PATH:P"
if not defined phpExe goto missing_php

:check_php
"%phpExe%" -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_sqlite') && extension_loaded('mbstring') ? 0 : 1);"
if errorlevel 1 goto missing_php
set "CARD_DB_PATH=%LOCALAPPDATA%\Fankatong\campus_card.sqlite3"
set "CARD_PRIVATE_DIR=%CD%\xkt-data"
set "CARD_PUBLIC_ORIGIN="
set "CARD_NO_DEMO=0"
if not exist "%LOCALAPPDATA%\Fankatong\" mkdir "%LOCALAPPDATA%\Fankatong"
if not exist "%LOCALAPPDATA%\Fankatong\" goto failed
echo Student: http://127.0.0.1:8081/
echo Admin:   http://127.0.0.1:8081/admin/
echo Keep this window open. Close it to stop the server.
"%phpExe%" -S 127.0.0.1:8081 -t "xkt"
if errorlevel 1 goto failed
exit /b 0

:missing_project
echo Place start.bat beside the xkt and xkt-data folders.
goto failed

:missing_php
echo PHP 8.2+ with pdo_sqlite and mbstring is required. Check phpStudy or PATH.

:failed
pause
exit /b 1
