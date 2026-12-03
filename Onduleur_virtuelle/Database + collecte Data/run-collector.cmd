@echo off
setlocal
"C:\xampp\php\php.exe" "%~dp0run-collector.php" >> "%~dp0collector-task.log" 2>&1
exit /b %ERRORLEVEL%
