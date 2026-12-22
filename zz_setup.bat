@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
echo [0] Pasang .env localhost (asal dari hosting disimpan sebagai .env.ASAL-DARI-HOSTING)...
pushd "."
if exist "zz_localhost_env.txt" (
  if exist ".env" if not exist ".env.ASAL-DARI-HOSTING" ren ".env" ".env.ASAL-DARI-HOSTING"
  copy /y "zz_localhost_env.txt" ".env" >nul
  "%PHP%" "%~dp0jana_kunci.php" ".env"
)
popd
if not exist "%MYSQL%" (
  echo [X] MySQL XAMPP tidak dijumpai di %MYSQL%
  pause & exit /b 1
)
"%MYSQL%" -u root -e "SELECT 1" >nul 2>nul
if errorlevel 1 (
  echo [X] MySQL belum berjalan. Buka XAMPP Control Panel dan tekan Start pada MySQL.
  pause & exit /b 1
)
echo [1] Cipta semula pangkalan data zz_jocupnm (data dummy sahaja)...
"%MYSQL%" -u root -e "DROP DATABASE IF EXISTS `zz_jocupnm`; CREATE DATABASE `zz_jocupnm` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 ( echo [X] Gagal cipta DB & pause & exit /b 1 )
echo [2] Cipta struktur jadual...
if exist "database\zz_struktur.sql" (
  "%MYSQL%" -u root --default-character-set=utf8mb4 zz_jocupnm < "database\zz_struktur.sql"
) else (
  "%PHP%" zz_demo_seed.php jocupnm
)
if errorlevel 1 ( echo [X] Struktur gagal - baca mesej di atas. & pause & exit /b 1 )
echo [3] Cipta akaun demo...
"%PHP%" zz_demo_users.php
if errorlevel 1 ( echo [X] Akaun demo gagal & pause & exit /b 1 )
echo.
echo SIAP. Pastikan Apache Start, kemudian buka http://localhost/zz_jocupnm/
start "" notepad "%CD%\zz_LOGIN-INFO.txt"
start "" http://localhost/zz_jocupnm/
pause
