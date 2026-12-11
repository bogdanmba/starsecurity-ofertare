@echo off
chcp 65001 >nul
title Ofertare Star Security
cd /d "%~dp0"

rem Herd pune PHP si Composer in %USERPROFILE%\.config\herd\bin; il adaugam in PATH
rem si cand fereastra a fost deschisa inainte de instalare. Comenzile folosesc "call",
rem pentru ca la Herd php poate fi un fisier .bat.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"

where php >nul 2>nul || (echo PHP nu a fost gasit. Deschide o data aplicatia Herd ^(sau instaleaz-o de pe https://herd.laravel.com/windows^), apoi porneste din nou. & pause & exit /b 1)
call php -r "exit(version_compare(PHP_VERSION, \"8.2.0\", \">=\") ? 0 : 1);" || (echo Ai nevoie de PHP 8.2 sau mai nou. Versiunea curenta: & call php -v & pause & exit /b 1)
call php -r "foreach ([\"zip\",\"pdo_sqlite\",\"mbstring\",\"fileinfo\",\"xml\"] as $e) if (!extension_loaded($e)) { echo \"Lipseste extensia PHP: $e\n\"; $x=1; } exit($x ?? 0);" || (echo Activeaza extensiile de mai sus in php.ini ^(in Herd: PHP - Extensions^). & pause & exit /b 1)

if not exist vendor\autoload.php (
  where composer >nul 2>nul || (echo Composer nu e instalat ^(vine cu Laravel Herd^). & pause & exit /b 1)
  echo Instalez dependentele PHP, dureaza cateva minute prima data...
  call composer install --no-interaction --no-dev --optimize-autoloader || (pause & exit /b 1)
)
if not exist public\build\manifest.json (
  where npm >nul 2>nul || (echo Lipseste interfata compilata si Node.js nu e instalat. & pause & exit /b 1)
  call npm ci --no-audit --no-fund && call npm run build || (pause & exit /b 1)
)

call php tools\setup-local.php || (pause & exit /b 1)

echo.
echo Aplicatia porneste la http://127.0.0.1:8000  (inchide fereastra ca s-o opresti)
start "" http://127.0.0.1:8000
call php artisan serve --host=127.0.0.1 --port=8000
pause
