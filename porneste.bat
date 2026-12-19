@echo off
chcp 65001 >nul
title Ofertare Star Security
cd /d "%~dp0"

rem Herd pune PHP si Composer in %USERPROFILE%\.config\herd\bin; il adaugam in PATH
rem si cand fereastra a fost deschisa inainte de instalare. Comenzile folosesc "call",
rem pentru ca la Herd php poate fi un fisier .bat.
if exist "%USERPROFILE%\.config\herd\bin" set "PATH=%USERPROFILE%\.config\herd\bin;%PATH%"

where php >nul 2>nul || (echo PHP nu a fost gasit. Deschide o data aplicatia Herd ^(sau instaleaz-o de pe https://herd.laravel.com/windows^), apoi porneste din nou. & pause & exit /b 1)
call php tools\verifica.php || (pause & exit /b 1)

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

rem Lucrarile lungi (citirea documentelor, OCR, generarea pachetului) ruleaza intr-o a doua fereastra,
rem minimizata, ca pagina sa ramana libera si sa arate pe ce pas e lucrul. Cele vechi se opresc singure.
call php artisan queue:restart >nul 2>nul
start "Ofertare - lucrari in fundal (nu inchide)" /min cmd /c "call php -d memory_limit=1G artisan queue:work --tries=1 --timeout=0 --sleep=1"

echo.
echo Aplicatia porneste la http://127.0.0.1:8000  (inchide fereastra ca s-o opresti)
start "" http://127.0.0.1:8000
rem Serverul PHP pornit direct (nu prin "artisan serve"): pe Windows procesul copil
rem pornit de artisan nu reusea sa incarce modulul curl. Mediul complet se mosteneste.
set PHP_CLI_SERVER_WORKERS=
cd public
call php -d max_execution_time=0 -d upload_max_filesize=100M -d post_max_size=512M -d max_file_uploads=100 -d memory_limit=1G -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
cd ..
pause
