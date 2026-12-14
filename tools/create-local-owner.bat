@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0" || exit /b 1
title Fankatong - Local DemoOwner
if not exist "xkt-data\mysql.demo.php" goto offline
"runtime\php\php.exe" -n -d extension_dir=runtime/php/ext -d extension=pdo_mysql tools/create-local-owner.php
set "RESULT=%ERRORLEVEL%"
pause
exit /b %RESULT%
:offline
echo Start the local server first.
pause
exit /b 1
