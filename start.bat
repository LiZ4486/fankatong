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
if not exist "xkt-data\mysql.local.php" goto missing_mysql_config

"%phpExe%" -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_mysql') && extension_loaded('mbstring') ? 0 : 1);"
if errorlevel 1 goto missing_php
"%phpExe%" -r "try { require 'xkt-data/db.php'; $db = new CardDb(require 'xkt-data/mysql.local.php'); $db->initialize(false, getenv('CARD_ADMIN_PASSWORD') ?: null); } catch (Throwable $e) { exit(1); }"
if errorlevel 1 goto mysql_unavailable

:serve
echo Database: MySQL
echo Student: http://127.0.0.1:8081/
echo Admin:   http://127.0.0.1:8081/admin/
echo Keep this window open. Close it to stop the server.
"%phpExe%" -S 127.0.0.1:8081 -t "xkt"
if errorlevel 1 goto failed
exit /b 0

:missing_project
echo Place start.bat beside the xkt and xkt-data folders.
goto failed

:missing_mysql_config
echo Create xkt-data/mysql.local.php with the MySQL settings described in README.md.
goto failed

:mysql_unavailable
echo Cannot initialize MySQL. Check the MySQL service and configuration, and import the schema for a new database.
goto failed

:missing_php
echo PHP 8.2+ with pdo_mysql and mbstring is required.

:failed
pause
exit /b 1
