@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0" || exit /b 1
if not exist "xkt\api.php" goto missing_project
if not exist "xkt-data\db.php" goto missing_project

set "phpExe=%CD%\runtime\php.exe"
if exist "%phpExe%" goto check_php
set "phpExe="
for %%P in (php.exe) do set "phpExe=%%~$PATH:P"
if defined phpExe goto check_php
set "phpExe=D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe"
if not exist "%phpExe%" goto missing_php

:check_php
set "CARD_PRIVATE_DIR=%CD%\xkt-data"
set "CARD_PUBLIC_ORIGIN="
set "CARD_DB_PATH="
if exist "xkt-data\mysql.local.php" goto use_mysql

:use_sqlite
set "dbDriver=pdo_sqlite"
set "CARD_NO_DEMO=0"
set "CARD_DB_PATH=%LOCALAPPDATA%\Fankatong\campus_card.sqlite3"
if not exist "%LOCALAPPDATA%\Fankatong\" mkdir "%LOCALAPPDATA%\Fankatong"
if not exist "%LOCALAPPDATA%\Fankatong\" goto failed
goto check_driver

:use_mysql
set "dbDriver=pdo_mysql"
set "CARD_NO_DEMO=1"

:check_driver
"%phpExe%" -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('%dbDriver%') && extension_loaded('mbstring') ? 0 : 1);"
if errorlevel 1 goto missing_php
if "%dbDriver%"=="pdo_sqlite" goto serve
"%phpExe%" -r "try { require 'xkt-data/db.php'; CardDb::connectMysql(require 'xkt-data/mysql.local.php'); } catch (Throwable $e) { exit(1); }"
if errorlevel 1 goto mysql_unavailable

:serve
echo Database driver: %dbDriver%
echo Student: http://127.0.0.1:8081/
echo Admin:   http://127.0.0.1:8081/admin/
echo Keep this window open. Close it to stop the server.
"%phpExe%" -S 127.0.0.1:8081 -t "xkt"
if errorlevel 1 goto failed
exit /b 0

:missing_project
echo Place start.bat beside the xkt and xkt-data folders.
goto failed

:mysql_unavailable
echo Cannot connect to MySQL. Start your MySQL service and check xkt-data/mysql.local.php.
goto failed

:missing_php
echo Use the Windows portable ZIP or install PHP 8.2+ with mbstring and the selected PDO driver.

:failed
pause
exit /b 1
