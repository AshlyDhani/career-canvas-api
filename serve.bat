@echo off
REM ---------------------------------------------------------------------------
REM Launch the Career Canvas API with a PHP that has the PostgreSQL driver.
REM
REM The default `php` on PATH (XAMPP 8.2) has no pdo_pgsql, so `php artisan serve`
REM from a normal terminal fails to reach Postgres. This uses Laragon's PHP 8.3
REM (which has pgsql enabled) regardless of which terminal you launch it from.
REM
REM Usage:  serve.bat          (defaults to port 8087; 8000 is taken locally)
REM         serve.bat 9000     (custom port)
REM ---------------------------------------------------------------------------
setlocal
set "PHP=C:\laragon\bin\php\php-8.3.28-Win32-vs16-x64\php.exe"
set "PORT=%~1"
if "%PORT%"=="" set "PORT=8087"

if not exist "%PHP%" (
  echo [serve.bat] PHP with pgsql not found at:
  echo    %PHP%
  echo Edit serve.bat and point PHP at a php.exe that has the pdo_pgsql extension.
  exit /b 1
)

cd /d "%~dp0"
echo Starting Career Canvas API on http://127.0.0.1:%PORT%
echo (PHP: %PHP%)
"%PHP%" artisan serve --host=127.0.0.1 --port=%PORT%
endlocal
